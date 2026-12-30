<?php

namespace App\Game;

use App\Enums\Building;
use App\Enums\MovementType;
use App\Enums\OrderStatus;
use App\Enums\Resource;
use App\Models\BuildOrder;
use App\Models\Movement;
use App\Models\TradeTransport;
use App\Models\Village;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Bereitet Angaben auf, die mehrere Seiten eines Dorfs zeigen.
 */
class VillageView
{
    public function __construct(
        private readonly Economy $economy,
        private readonly Movements $movements,
        private readonly Garrison $garrison,
        private readonly Recruitment $recruitment,
        private readonly TroopRules $troops,
    ) {}

    /**
     * Was oben neben dem Dorfnamen steht. Die Angriffe zählen für alle Dörfer des
     * Spielers in dieser Welt, damit ihm keiner entgeht.
     *
     * @return array{population: int, populationCapacity: int, attacks: int, attackedVillage: int|null}
     */
    public function headline(Village $village): array
    {
        $attacks = $this->attacksOn(Village::where('user_id', $village->user_id)->where('world_id', $village->world_id)->pluck('id')->all());

        return [
            'population' => $this->garrison->populationUsed($village),
            'populationCapacity' => $this->troops->populationCapacity($village->level(Building::Farm)),
            'attacks' => array_sum($attacks),
            'attackedVillage' => array_key_first($attacks),
        ];
    }

    /**
     * Angriffe auf dem Weg zu diesen Dörfern. Spionage bleibt unbemerkt und zählt nicht.
     *
     * @param  list<int>  $ids
     * @return array<int, int> Anzahl je Dorf, zuerst das Dorf, das als nächstes getroffen wird; Dörfer ohne Angriff fehlen
     */
    private function attacksOn(array $ids): array
    {
        return Movement::whereIn('target_village_id', $ids)->where('status', OrderStatus::Active)->where('type', MovementType::Attack)
            ->groupBy('target_village_id')->selectRaw('target_village_id, count(*) as total')->orderByRaw('min(arrives_at), target_village_id')
            ->pluck('total', 'target_village_id')->map(fn ($total): int => (int) $total)->all();
    }

    /**
     * Alle Dörfer eines Spielers auf einen Blick. Fragt je Angabe nur einmal,
     * egal wie viele Dörfer es sind.
     *
     * @param  Collection<int, Village>  $villages
     * @return Collection<int, array<string, mixed>>
     */
    public function overview(Collection $villages, CarbonImmutable $now): Collection
    {
        $ids = $villages->pluck('id')->all();
        $troops = $this->garrison->belongingToEach($ids);
        $orders = BuildOrder::whereIn('village_id', $ids)->where('status', OrderStatus::Active)->oldest('id')->get()->groupBy('village_id');
        $attacks = $this->attacksOn($ids);
        $transports = $this->transportsTo($ids)->groupBy('target_village_id');

        return $villages->toBase()->map(fn (Village $village): array => [
            'village' => $village,
            ...$this->resources($village, $now, $transports->get($village->id) ?? new Collection),
            'population' => $this->garrison->populationUsed($village, $orders->get($village->id) ?? [], $troops[$village->id] ?? []),
            'populationCapacity' => $this->troops->populationCapacity($village->level(Building::Farm)),
            'building' => $orders->get($village->id)?->map(fn (BuildOrder $order): string => "{$order->building->label()} {$order->target_level}")->implode(', '),
            'attacks' => $attacks[$village->id] ?? 0,
        ]);
    }

    /**
     * Händler, die noch auf dem Weg zu diesen Dörfern sind.
     *
     * @param  list<int>  $ids
     * @return Collection<int, TradeTransport>
     */
    private function transportsTo(array $ids): Collection
    {
        return TradeTransport::whereIn('target_village_id', $ids)->where('status', OrderStatus::Active)
            ->orderBy('arrives_at')->orderBy('id')->get()->toBase();
    }

    /**
     * @param  Collection<int, TradeTransport>|null  $transports  Lieferungen hierher, falls schon geladen
     * @return array{resources: list<array<string, mixed>>, capacity: int}
     */
    public function resources(Village $village, CarbonImmutable $now, ?Collection $transports = null): array
    {
        $transports ??= $this->transportsTo([$village->id]);
        $storage = $village->level(Building::Storage);

        return [
            'capacity' => $this->economy->storageCapacity($storage),
            'resources' => array_map(function (Resource $resource) use ($village, $now, $storage, $transports): array {
                $level = $village->level($resource->producer());
                $stock = $village->stockAt($resource, $now);

                return [
                    'key' => $resource->value,
                    'label' => $resource->label(),
                    'milli' => $stock,
                    'perHour' => $this->economy->effectivePerHour($level),
                    'msUntilFull' => $this->economy->msUntilFull($stock, $level, $storage, array_values($transports->map(fn (TradeTransport $transport): array => [
                        'ms' => $transport->arrives_at->getTimestampMs() - $now->getTimestampMs(),
                        'amount' => $transport->goods()[$resource->value],
                    ])->all())),
                ];
            }, Resource::cases()),
        ];
    }

    /**
     * Alles, was gerade im Dorf steht, samt Unterstützung und Einheiten, die
     * fertig, aber noch nicht verbucht sind.
     *
     * @return array<string, int>
     */
    public function troops(Village $village, CarbonImmutable $now): array
    {
        $total = [];
        foreach ($this->garrison->groupsAt($village->id) as $group) {
            foreach ($group as $unit => $amount) {
                $total[$unit] = ($total[$unit] ?? 0) + $amount;
            }
        }
        foreach ($this->recruitment->queue($village) as $order) {
            $total[$order->unit->value] = ($total[$order->unit->value] ?? 0) + $order->completedAt($now) - $order->completed;
        }

        return array_filter($total);
    }

    /**
     * Eigene Truppen unterwegs und fremde, die auf dem Weg hierher sind.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function movements(Village $village, CarbonImmutable $now): Collection
    {
        return Movement::with(['units', 'origin:id,name,x,y', 'target:id,name,x,y'])
            ->where('status', OrderStatus::Active)
            ->where(fn ($query) => $query
                ->where('home_village_id', $village->id)
                // Fremde Späher bleiben unbemerkt.
                ->orWhere(fn ($q) => $q->where('target_village_id', $village->id)
                    ->whereIn('type', [MovementType::Attack, MovementType::Support])))
            ->orderBy('arrives_at')->orderBy('id')->get()
            ->map(function (Movement $movement) use ($village, $now): array {
                $own = $movement->home_village_id === $village->id;

                return [
                    'id' => $movement->id,
                    'label' => $movement->type->label(),
                    'own' => $own,
                    'danger' => ! $own && $movement->type === MovementType::Attack,
                    'other' => $movement->target_village_id === $village->id ? $movement->origin : $movement->target,
                    'inbound' => $movement->target_village_id === $village->id,
                    'ms' => $movement->arrives_at->getTimestampMs() - $now->getTimestampMs(),
                    // Wie stark ein Angriff ist, erfährt der Verteidiger nicht.
                    'units' => $own ? $movement->amounts() : null,
                    'canRecall' => $own && $this->movements->canRecall($movement, $now),
                ];
            })->toBase();
    }
}
