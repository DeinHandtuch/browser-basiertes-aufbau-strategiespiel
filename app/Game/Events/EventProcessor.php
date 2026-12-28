<?php

namespace App\Game\Events;

use App\Enums\EventStatus;
use App\Enums\WorldGoal;
use App\Exceptions\GameRuleException;
use App\Game\Victory\Goals;
use App\Game\VillageLock;
use App\Game\Worlds;
use App\Models\GameEvent;
use App\Models\Village;
use App\Models\World;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Arbeitet fällige Ereignisse streng nach Zeit ab.
 *
 * Eine Datenbanksperre sorgt dafür, dass immer nur ein Prozess arbeitet: der
 * Worker oder eine Spieleraktion, die Rückstände nachholt.
 */
class EventProcessor
{
    private const int MAX_ATTEMPTS = 5;

    public function __construct(private readonly Worlds $worlds, private readonly Goals $goals) {}

    /**
     * @param  int  $waitSeconds  so lange auf einen anderen Prozess warten
     * @return int Anzahl der erledigten Ereignisse
     */
    public function processDue(CarbonInterface $until, int $limit = 500, int $waitSeconds = 3): int
    {
        // Der Normalfall: Nichts zu tun, also auch keine Sperre nötig.
        if (! GameEvent::due($until)->exists()) {
            return 0;
        }

        return $this->locked($waitSeconds, fn (): int => $this->worlds->run(null, function () use ($until, $limit): int {
            // Der Worker läuft lange, die Einstellungen der Welten können sich ändern.
            $this->worlds->forget();

            return $this->work($until, $limit);
        })) ?? 0;
    }

    /**
     * Prüft in allen Welten, ob jemand die Herrschaft gewonnen oder verloren
     * hat. Eroberungen melden sich selbst, hier geht es um Änderungen in
     * Stämmen, neue Spieler und gelöschte Konten.
     */
    public function watchGoals(): void
    {
        $this->locked(1, function (): bool {
            $now = CarbonImmutable::now();
            // Erst muss alles Fällige passiert sein.
            if (! GameEvent::due($now)->exists()) {
                foreach (World::whereIn('goal', [WorldGoal::Tribe, WorldGoal::Player])->whereNull('finished_at')->pluck('id') as $id) {
                    $this->goals->check($id, $now);
                }
            }

            return true;
        });
    }

    /**
     * Führt etwas aus, während kein Ereignis abgearbeitet wird.
     *
     * @template T
     *
     * @param  Closure(): T  $action
     * @return T
     */
    public function paused(Closure $action): mixed
    {
        return $this->locked(10, $action)
            ?? throw new GameRuleException('Der Server ist gerade beschäftigt. Bitte versuche es gleich noch einmal.');
    }

    /** @return mixed null, wenn ein anderer Prozess zu lange arbeitet */
    private function locked(int $waitSeconds, Closure $action): mixed
    {
        $lock = DB::getDatabaseName().':events';
        if (DB::scalar('select get_lock(?, ?)', [$lock, $waitSeconds]) !== 1) {
            return null;
        }

        try {
            return $action();
        } finally {
            DB::scalar('select release_lock(?)', [$lock]);
        }
    }

    /** Ereignisse aller Welten in einer Reihe; jedes Sperren wechselt in die passende Welt. */
    private function work(CarbonInterface $until, int $limit): int
    {
        for ($count = 0; $count < $limit; $count++) {
            // Jedes Mal neu suchen: Ein Ereignis kann weitere auslösen.
            $event = GameEvent::due($until)->first();
            if ($event === null || ! $this->process($event)) {
                break;
            }
        }

        return $count;
    }

    /** @return bool ob es mit dem nächsten Ereignis weitergehen darf */
    private function process(GameEvent $event): bool
    {
        try {
            $handler = app($event->type->handler());
            $villageIds = $handler->villageIds($event);

            DB::transaction(function () use ($event, $handler, $villageIds): void {
                // Reihenfolge der Sperren überall gleich: Dörfer, dann Ereignis.
                $villages = VillageLock::acquire($villageIds);

                $current = GameEvent::lockForUpdate()->findOrFail($event->id);
                if ($current->status !== EventStatus::Pending) {
                    return; // inzwischen abgebrochen
                }

                $handler->handle($current, $villages);
                // In derselben Transaktion: Ist das Ziel dadurch schon erreicht, darf nichts mehr dazwischenkommen.
                $conquered = $villages->first(fn (Village $village): bool => $village->wasChanged('user_id'));
                if ($conquered !== null) {
                    $this->goals->check($conquered->world_id, $current->due_at);
                }

                $current->forceFill(['status' => EventStatus::Done, 'processed_at' => now()])->save();
            }, 3);

            return true;
        } catch (Throwable $e) {
            return $this->recordFailure($event, $e);
        }
    }

    private function recordFailure(GameEvent $event, Throwable $e): bool
    {
        $attempts = $event->attempts + 1;
        $givenUp = $attempts >= self::MAX_ATTEMPTS;

        Log::log($givenUp ? 'critical' : 'warning', "Ereignis {$event->id} gescheitert (Versuch {$attempts})", ['exception' => $e]);

        GameEvent::whereKey($event->id)->update([
            'attempts' => $attempts,
            'error' => mb_substr($e->getMessage(), 0, 1000),
            'status' => $givenUp ? EventStatus::Failed : EventStatus::Pending,
        ]);

        // Vorerst anhalten, damit die Reihenfolge stimmt. Nach fünf Versuchen
        // überspringen, sonst stünde die ganze Welt still.
        return $givenUp;
    }
}
