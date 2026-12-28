<?php

namespace App\Game;

use App\Exceptions\GameRuleException;
use App\Game\Events\EventProcessor;
use App\Models\GameEvent;
use App\Models\User;
use App\Models\Village;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rahmen für alles, was ein Spieler in seinem Dorf tut: Rückstände nachholen,
 * Dorf sperren, Besitz prüfen, Rohstoffe abrechnen, Aktion ausführen, speichern.
 */
class VillageAction
{
    public function __construct(private readonly EventProcessor $events, private readonly Worlds $worlds) {}

    /**
     * @template T
     *
     * @param  Closure(Village, CarbonImmutable, Collection<int, Village>): T  $action
     * @param  list<int>  $alsoLock  weitere Dörfer, die sich ändern
     * @param  bool  $acrossWorlds  nur zum Löschen eines Kontos: Dörfer aus mehreren Welten
     * @return T
     */
    public function run(User $user, int $villageId, Closure $action, array $alsoLock = [], bool $acrossWorlds = false): mixed
    {
        for ($try = 0; $try < 5; $try++) {
            $this->events->processDue(now());

            $done = false;
            $result = DB::transaction(function () use ($user, $villageId, $action, $alsoLock, $acrossWorlds, &$done): mixed {
                $villages = VillageLock::acquire([$villageId, ...$alsoLock]);
                $village = $villages[$villageId];
                abort_unless($village->user_id === $user->id, 404);
                // Zwischen den Welten gibt es keine Wege.
                abort_unless($acrossWorlds || $villages->every('world_id', $village->world_id), 404);
                $this->worlds->use($village->world_id);
                // Ein Konto lässt sich auch dann noch löschen.
                if (! $acrossWorlds) {
                    $this->worlds->current()->mustRun();
                }

                // Erst mit der Sperre gilt die Uhrzeit. Ist seit dem Nachholen
                // noch etwas fällig geworden, muss es vor dieser Aktion passieren.
                $now = CarbonImmutable::now();
                if (GameEvent::due($now)->exists()) {
                    return null;
                }

                $village->settle($now);
                $result = $action($village, $now, $villages);
                $village->save();
                $done = true;

                return $result;
            }, 3);

            if ($done) {
                return $result;
            }
        }

        throw new GameRuleException('Der Server holt gerade Rückstände auf. Bitte versuche es gleich noch einmal.');
    }
}
