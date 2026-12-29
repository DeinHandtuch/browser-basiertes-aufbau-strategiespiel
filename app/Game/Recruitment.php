<?php

namespace App\Game;

use App\Enums\Building;
use App\Enums\EventType;
use App\Enums\OrderStatus;
use App\Enums\Resource;
use App\Enums\Unit;
use App\Exceptions\GameRuleException;
use App\Models\GameEvent;
use App\Models\RecruitmentOrder;
use App\Models\Village;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * Ausbildung von Truppen. Setzt ein gesperrtes Dorf voraus.
 *
 * Einheiten werden einzeln fertig. Statt für jede ein Ereignis anzulegen,
 * berechnet settle() wie bei den Rohstoffen, wie viele es bis jetzt sind.
 */
class Recruitment
{
    public function __construct(
        private readonly TroopRules $rules,
        private readonly Garrison $garrison,
    ) {}

    /** @return Collection<int, RecruitmentOrder> */
    public function queue(Village $village): Collection
    {
        return RecruitmentOrder::where('village_id', $village->id)
            ->where('status', OrderStatus::Active)->oldest('id')->get();
    }

    /** Stellt alle bis zum Zeitpunkt fertigen Einheiten ins Dorf. */
    public function settle(Village $village, CarbonInterface $time): void
    {
        foreach ($this->queue($village) as $order) {
            $completed = $order->completedAt($time);
            if ($completed <= $order->completed) {
                continue;
            }
            $this->garrison->add($village->id, $village->id, [$order->unit->value => $completed - $order->completed]);

            $order->completed = $completed;
            if ($completed === $order->amount) {
                $order->status = OrderStatus::Done;
            }
            $order->save();
        }
    }

    /** Warum die Einheit hier grundsätzlich nicht ausgebildet werden kann. */
    public function obstacle(Village $village, Unit $unit): ?string
    {
        return $village->level($unit->building()) < $unit->requiredLevel()
            ? "Benötigt {$unit->building()->label()} {$unit->requiredLevel()}."
            : null;
    }

    /**
     * Einheiten zur Auswahl, mit Preis, Dauer und möglicher Anzahl.
     *
     * @param  Collection<int, RecruitmentOrder>  $queue
     * @return list<array{unit: Unit, cost: array<string, int>, duration: int, obstacle: string|null, max: int}>
     */
    public function options(Village $village, Building $building, Collection $queue, CarbonImmutable $now): array
    {
        $units = array_values(array_filter(Unit::cases(), fn (Unit $unit): bool => $unit->building() === $building));

        return array_map(function (Unit $unit) use ($village, $building, $queue, $now): array {
            $cost = $this->rules->cost($unit, 1);
            $affordable = min(array_map(
                fn (Resource $r): int => intdiv($village->stockAt($r, $now), $cost[$r->value] * Economy::MILLI),
                Resource::cases(),
            ));

            return [
                'unit' => $unit,
                'cost' => $cost,
                'duration' => $this->rules->trainingMs($unit, $village->level($building)),
                'obstacle' => $this->obstacle($village, $unit) ?? $this->busy($building, $queue),
                'max' => min($affordable, $this->room($village, $unit), config('game.troops.max_per_order')),
            ];
        }, $units);
    }

    /**
     * Ob das Gebäude gerade keinen Auftrag mehr annimmt.
     *
     * @param  Collection<int, RecruitmentOrder>  $queue
     */
    private function busy(Building $building, Collection $queue): ?string
    {
        $running = $queue->filter(fn (RecruitmentOrder $o): bool => $o->unit->building() === $building)->count();

        return $running >= config('game.troops.queue_size')
            ? "{$building->label()}: Hier ".($running === 1 ? 'läuft schon ein Auftrag' : "laufen schon {$running} Aufträge").', mehr geht gerade nicht.'
            : null;
    }

    /** Freie Plätze für diese Einheit, begrenzt durch Bauernhof und Residenz. */
    public function room(Village $village, Unit $unit): int
    {
        $owned = $this->garrison->belongingTo($village->id);
        $free = $this->rules->populationCapacity($village->level(Building::Farm)) - $this->garrison->populationUsed($village, troops: $owned);
        $room = max(0, intdiv($free, $unit->population()));

        // Je Stufe der Residenz ein Statthalter
        return $unit === Unit::Governor
            ? min($room, max(0, $village->level(Building::Residence) - ($owned[$unit->value] ?? 0)))
            : $room;
    }

    public function enqueue(Village $village, CarbonImmutable $now, Unit $unit, int $amount): RecruitmentOrder
    {
        if ($obstacle = $this->obstacle($village, $unit)) {
            throw new GameRuleException($obstacle);
        }

        $queue = $this->queue($village);
        $sameBuilding = $queue->filter(fn (RecruitmentOrder $o): bool => $o->unit->building() === $unit->building());
        if ($busy = $this->busy($unit->building(), $queue)) {
            throw new GameRuleException($busy);
        }
        if ($amount > $this->room($village, $unit)) {
            throw new GameRuleException($unit === Unit::Governor
                ? 'Dafür reichen Residenz oder Bauernhof nicht aus.'
                : 'Dein Bauernhof kann so viele Truppen nicht ernähren.');
        }

        $village->pay($this->rules->cost($unit, $amount));

        $perUnit = $this->rules->trainingMs($unit, $village->level($unit->building()));
        $startsAt = $sameBuilding->last()?->finishes_at ?? $now;

        $order = RecruitmentOrder::forceCreate([
            'village_id' => $village->id,
            'unit' => $unit,
            'amount' => $amount,
            'completed' => 0,
            'ms_per_unit' => $perUnit,
            'starts_at' => $startsAt,
            'finishes_at' => $startsAt->addMilliseconds($perUnit * $amount),
            'status' => OrderStatus::Active,
        ]);
        GameEvent::schedule(EventType::RecruitmentFinished, $order->id, $order->finishes_at);

        return $order;
    }

    /**
     * Bricht eine Ausbildung ab. Fertige Einheiten hat settle() schon ins Dorf
     * gestellt, für den Rest gibt es einen Teil der Kosten zurück.
     */
    public function cancel(Village $village, CarbonImmutable $now, int $orderId): RecruitmentOrder
    {
        $queue = $this->queue($village);
        $order = $queue->firstWhere('id', $orderId) ?? throw new GameRuleException('Diese Ausbildung läuft nicht mehr.');

        $percent = config('game.troops.refund_percent');
        $village->receive(array_map(
            fn (int $amount): int => intdiv($amount * $percent, 100),
            $this->rules->cost($order->unit, $order->amount - $order->completed),
        ));

        $order->status = OrderStatus::Cancelled;
        $order->save();
        GameEvent::cancel(EventType::RecruitmentFinished, $order->id);

        // Was im selben Gebäude dahinter wartet, rückt um die freie Zeit vor.
        $saved = $order->finishes_at->getTimestampMs() - $order->starts_at->max($now)->getTimestampMs();
        foreach ($queue as $later) {
            if ($later->id > $order->id && $later->unit->building() === $order->unit->building()) {
                $later->starts_at = $later->starts_at->subMilliseconds($saved);
                $later->finishes_at = $later->finishes_at->subMilliseconds($saved);
                $later->save();
                GameEvent::reschedule(EventType::RecruitmentFinished, $later->id, $later->finishes_at);
            }
        }

        return $order;
    }
}
