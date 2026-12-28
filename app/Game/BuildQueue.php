<?php

namespace App\Game;

use App\Enums\Building;
use App\Enums\EventType;
use App\Enums\OrderStatus;
use App\Exceptions\GameRuleException;
use App\Models\BuildOrder;
use App\Models\GameEvent;
use App\Models\Village;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Bauaufträge annehmen, vorziehen und abbrechen. Alle Änderungen setzen ein
 * gesperrtes, abgerechnetes Dorf voraus (siehe VillageAction).
 */
class BuildQueue
{
    public function __construct(
        private readonly Construction $construction,
        private readonly Economy $economy,
        private readonly Garrison $garrison,
        private readonly TroopRules $troops,
    ) {}

    /** So viele Aufträge passen in die Bauschleife. Ein hohes Hauptgebäude schaltet weitere frei. */
    public function slots(Village $village): int
    {
        $level = $village->level(Building::Headquarters);
        $extra = array_filter(config('game.construction.extra_slots'), fn (int $needed): bool => $level >= $needed);

        return config('game.construction.queue_size') + count($extra);
    }

    /**
     * Bevölkerung, die Truppen und geplante Gebäude noch übrig lassen. Negativ,
     * wenn das Dorf schon mehr hat, als der Bauernhof ernährt.
     *
     * @param  Collection<int, BuildOrder>  $queue
     */
    public function freePopulation(Village $village, Collection $queue): int
    {
        return $this->troops->populationCapacity($village->level(Building::Farm)) - $this->garrison->populationUsed($village, $queue);
    }

    /**
     * Warum die nächste Stufe gerade nicht möglich ist, abgesehen von fehlenden
     * Rohstoffen. Null, wenn nichts dagegen spricht.
     *
     * @param  Collection<int, BuildOrder>  $queue
     * @param  int  $free  freie Bevölkerung, siehe freePopulation()
     */
    public function obstacle(Village $village, Building $building, Collection $queue, int $free): ?string
    {
        $levels = $village->plannedLevels($queue);
        $next = $levels[$building->value] + 1;

        if ($next > $building->maxLevel()) {
            return 'Höchste Stufe erreicht.';
        }

        $missing = $this->construction->missingRequirements($building, $levels);
        if ($missing !== []) {
            $names = array_map(fn (string $key, int $level): string => Building::from($key)->label()." {$level}", array_keys($missing), $missing);

            return 'Benötigt '.implode(', ', $names).'.';
        }

        if ($queue->count() >= $this->slots($village)) {
            return 'Die Bauschleife ist voll.';
        }

        if (max($this->construction->cost($building, $next)) > $this->economy->storageCapacity($village->level(Building::Storage))) {
            return 'Dein Lager ist zu klein.';
        }

        $needed = $this->construction->population($building, $next) - $this->construction->population($building, $next - 1);
        if ($needed > 0 && $needed > $free) {
            return 'Dein Bauernhof ernährt nicht genug Bevölkerung.';
        }

        return null;
    }

    /**
     * @param  int  $expectedLevel  Stufe, die der Spieler gesehen hat. Fängt
     *                              doppelte Klicks und veraltete Seiten ab.
     */
    public function enqueue(Village $village, CarbonImmutable $now, Building $building, int $expectedLevel): BuildOrder
    {
        $queue = $village->buildQueue();
        $levels = $village->plannedLevels($queue);
        $level = $levels[$building->value] + 1;

        if ($level !== $expectedLevel) {
            throw new GameRuleException('Der Ausbau hat sich inzwischen geändert. Bitte prüfe die Bauschleife.');
        }
        if ($obstacle = $this->obstacle($village, $building, $queue, $this->freePopulation($village, $queue))) {
            throw new GameRuleException($obstacle);
        }

        $cost = $this->construction->cost($building, $level);
        $village->pay($cost);

        // Ein wartender Auftrag beginnt nahtlos nach dem letzten und profitiert
        // schon von einem Hauptgebäude, das vor ihm fertig wird.
        $startsAt = $queue->last()?->finishes_at ?? $now;
        $duration = $this->construction->duration($building, $level, $levels[Building::Headquarters->value]);

        $order = $village->buildOrders()->forceCreate([
            'building' => $building,
            'target_level' => $level,
            ...$cost,
            'starts_at' => $startsAt,
            'finishes_at' => $startsAt->addMilliseconds($duration),
            'status' => OrderStatus::Active,
        ]);
        GameEvent::schedule(EventType::BuildFinished, $order->id, $order->finishes_at);

        return $order;
    }

    /**
     * Beendet einen Auftrag sofort, wenn er fast fertig ist. Was vor ihm in der
     * Bauschleife steht, ist es dann erst recht und wird mit beendet. Alles
     * danach rückt um die gesparte Zeit vor.
     */
    public function finishNow(Village $village, CarbonImmutable $now, int $orderId): BuildOrder
    {
        $queue = $village->buildQueue();
        $order = $queue->firstWhere('id', $orderId) ?? throw new GameRuleException('Dieser Auftrag läuft nicht mehr.');
        $limit = config('game.construction.instant_finish_seconds');
        $saved = $order->finishes_at->getTimestampMs() - $now->getTimestampMs();
        if ($limit <= 0 || $saved > $limit * 1000) {
            throw new GameRuleException('Sofort fertigstellen geht erst kurz vor Schluss.');
        }

        foreach ($queue as $entry) {
            if ($entry->id <= $order->id) {
                $entry->starts_at = $entry->starts_at->min($now);
                $entry->finishes_at = $now;
            } else {
                $entry->starts_at = $entry->starts_at->subMilliseconds($saved);
                $entry->finishes_at = $entry->finishes_at->subMilliseconds($saved);
            }
            $entry->save();
            // Fertig wird er wie immer durch sein Ereignis, nur eben früher.
            GameEvent::reschedule(EventType::BuildFinished, $entry->id, $entry->finishes_at);
        }

        return $order;
    }

    /**
     * Bricht den letzten Auftrag ab. Frühere bleiben fest, weil spätere auf
     * ihnen aufbauen können.
     */
    public function cancel(Village $village, int $orderId): BuildOrder
    {
        $order = $village->buildQueue()->last();
        if ($order?->id !== $orderId) {
            throw new GameRuleException('Nur der letzte Auftrag in der Bauschleife lässt sich abbrechen.');
        }

        $percent = config('game.construction.refund_percent');
        $village->receive(array_map(
            fn (int $amount): int => intdiv($amount * $percent, 100),
            ['wood' => $order->wood, 'clay' => $order->clay, 'iron' => $order->iron],
        ));

        $order->status = OrderStatus::Cancelled;
        $order->save();
        GameEvent::cancel(EventType::BuildFinished, $order->id);

        return $order;
    }
}
