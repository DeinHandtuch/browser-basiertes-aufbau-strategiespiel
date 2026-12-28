<?php

namespace App\Game;

use App\Enums\Building;
use App\Enums\EventType;
use App\Enums\OrderStatus;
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

        $sameBuilding = $this->queue($village)->filter(fn (RecruitmentOrder $o): bool => $o->unit->building() === $unit->building());
        if ($sameBuilding->count() >= config('game.troops.queue_size')) {
            throw new GameRuleException("{$unit->building()->label()}: Die Warteschlange ist voll.");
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
}
