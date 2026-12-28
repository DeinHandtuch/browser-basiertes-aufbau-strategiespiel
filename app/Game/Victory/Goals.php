<?php

namespace App\Game\Victory;

use App\Enums\EventType;
use App\Enums\OrderStatus;
use App\Enums\WorldGoal;
use App\Exceptions\GameRuleException;
use App\Game\Worlds;
use App\Models\GameEvent;
use App\Models\Tribe;
use App\Models\TribeMember;
use App\Models\Victory;
use App\Models\Village;
use App\Models\World;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Siegziele einer Welt: überwacht die Herrschaft und beendet die Welt.
 *
 * Alles hier läuft nur, während kein anderer Prozess Ereignisse abarbeitet,
 * siehe EventProcessor. Der Sieg selbst ist ein Ereignis: So passiert er genau
 * zu seinem Zeitpunkt, vor allem Späteren, auch wenn der Server im Rückstand ist.
 */
class Goals
{
    public function __construct(private readonly Standings $standings, private readonly Worlds $worlds) {}

    /** Setzt das Ziel einer Welt, die noch keines hat. Danach steht es fest. */
    public function set(int $worldId, array $goal): World
    {
        return DB::transaction(function () use ($worldId, $goal): World {
            $world = World::lockForUpdate()->findOrFail($worldId);
            if ($world->goal !== WorldGoal::None || $world->isFinished()) {
                throw new GameRuleException('Das Ziel dieser Welt steht schon fest.');
            }
            $world->forceFill($goal)->save();
            $this->start($world);

            return $world;
        }, 3);
    }

    public function start(World $world): void
    {
        if ($world->goal === WorldGoal::Round) {
            GameEvent::schedule(EventType::WorldEnded, $world->id, $world->goal_ends_at);
        }
    }

    /** Hat jemand die Herrschaft gewonnen oder verloren? Zeitpunkt ist $time. */
    public function check(int $worldId, CarbonImmutable $time): void
    {
        DB::transaction(function () use ($worldId, $time): void {
            $world = World::lockForUpdate()->find($worldId);
            if ($world !== null && $world->goal->isDominance() && ! $world->isFinished()) {
                $this->follow($world, $time);
            }
        }, 3);
    }

    /** Die Zeit ist um. Setzt eine laufende Transaktion voraus. */
    public function end(int $worldId, CarbonImmutable $time): void
    {
        $world = World::lockForUpdate()->find($worldId);
        if ($world === null || $world->isFinished()) {
            return;
        }
        // Laufende Aktionen abwarten. Spätere sehen, dass die Welt beendet ist.
        $villages = Village::where('world_id', $world->id)->forceIndex('primary')->orderBy('id')->lockForUpdate()->get();

        if ($world->goal->isDominance()) {
            // Ein Stamm kann seit der letzten Prüfung Mitglieder verloren haben.
            $before = $world->leader_since;
            $leader = $world->leader_id;
            $this->follow($world, $time);
            if ($world->leader_id === null || $world->leader_id !== $leader || ! $world->leader_since->equalTo($before)) {
                return;
            }
        }

        $winner = $this->standings->ranked($world)->when($world->goal->isDominance(), fn ($query) => $query->having('id', $world->leader_id))->first();
        if ($winner !== null) {
            $this->honour($world, $winner, $time);
        }
        $this->freeze($world, $villages, $time);
    }

    private function follow(World $world, CarbonImmutable $time): void
    {
        [$leader, $share] = $this->dominating($world, $time);

        $world->leader_share = $share;
        if ($leader !== $world->leader_id) {
            $world->leader_id = $leader;
            $world->leader_since = $leader === null ? null : $time;
            GameEvent::cancel(EventType::WorldEnded, $world->id);
            if ($leader !== null) {
                GameEvent::schedule(EventType::WorldEnded, $world->id, $world->victoryAt());
            }
        }
        $world->save();
    }

    /** @return array{int|null, float|null} wer herrscht und mit welchem Anteil in Prozent */
    private function dominating(World $world, CarbonImmutable $time): array
    {
        $total = $this->standings->playerVillages($world);
        if ($total < max(1, $world->goal_min_villages) || $time->lessThan($world->goal_starts_at)) {
            return [null, null];
        }

        $counts = $this->standings->ranked($world)->pluck('villages', 'id');
        $most = (int) $counts->first();
        if ($most * 100 < $world->goal_percent * $total) {
            return [null, null];
        }
        // Bei Gleichstand bleibt es beim bisherigen, sonst herrscht noch niemand.
        $top = $counts->filter(fn ($villages): bool => (int) $villages === $most)->keys();
        $leader = $top->contains($world->leader_id) ? $world->leader_id : ($top->count() === 1 ? $top->first() : null);

        // Abrunden, damit nie mehr dasteht, als erreicht ist
        return $leader === null ? [null, null] : [$leader, floor($most * 1000 / $total) / 10];
    }

    private function honour(World $world, object $winner, CarbonImmutable $time): void
    {
        $tribe = $world->tribeWins() ? Tribe::findOrFail($winner->id) : null;
        $victory = Victory::forceCreate([
            'world_id' => $world->id, 'world_name' => $world->name, 'goal' => $world->goal,
            'user_id' => $tribe === null ? $winner->id : null,
            'tribe_name' => $tribe?->name, 'tribe_tag' => $tribe?->tag,
            'villages' => $winner->villages, 'points' => $winner->points, 'won_at' => $time,
        ]);
        $victory->winners()->attach($tribe === null ? [$winner->id]
            : TribeMember::where('tribe_id', $tribe->id)->where('joined_at', '<=', $time->subSeconds($world->latecomerSeconds()))->pluck('user_id')->all());
    }

    /** Ab jetzt ändert sich nichts mehr: letzte Abrechnung, alles Laufende verfällt. */
    private function freeze(World $world, iterable $villages, CarbonImmutable $time): void
    {
        $this->worlds->run($world, function () use ($villages, $time): void {
            $villages->load('buildings');
            foreach ($villages as $village) {
                // Bei Rückstand kann ein eben erst gegründetes Dorf schon weiter sein.
                if ($village->resources_at->lessThan($time)) {
                    $village->settle($time);
                    $village->save();
                }
            }
        });

        foreach (GameEvent::ORDERS as [$type, $table, $column]) {
            $here = fn () => DB::table('villages')->select('id')->where('world_id', $world->id);
            GameEvent::where('type', $type)->where('status', 'pending')
                ->whereIn('reference_id', DB::table($table)->select('id')->whereIn($column, $here()))->update(['status' => 'cancelled']);
            DB::table($table)->where('status', OrderStatus::Active)->whereIn($column, $here())->update(['status' => OrderStatus::Cancelled]);
        }
        GameEvent::cancel(EventType::WorldEnded, $world->id);

        $world->forceFill(['finished_at' => $time, 'is_open' => false])->save();
        $this->worlds->forget();
    }
}
