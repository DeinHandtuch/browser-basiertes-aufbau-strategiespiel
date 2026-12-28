<?php

namespace App\Game;

use App\Enums\OrderStatus;
use App\Exceptions\GameRuleException;
use App\Models\BuildOrder;
use App\Models\Village;
use Illuminate\Support\Facades\DB;

/**
 * Buch über alle Truppen, die gerade in Dörfern stehen.
 *
 * Jede Truppe gehört dauerhaft zu ihrem Heimatdorf, auch wenn sie anderswo
 * steht. Änderungen setzen die Sperre auf dem Standort voraus.
 */
class Garrison
{
    public function __construct(private readonly TroopRules $rules, private readonly Construction $construction) {}

    /** @param  array<string, int>  $amounts */
    public function add(int $villageId, int $homeId, array $amounts): void
    {
        foreach (array_filter($amounts) as $unit => $amount) {
            $key = ['village_id' => $villageId, 'home_village_id' => $homeId, 'unit' => $unit];
            DB::table('village_units')->upsert([...$key, 'amount' => $amount], array_keys($key), [
                'amount' => DB::raw('amount + values(amount)'),
            ]);
        }
    }

    /** @param  array<string, int>  $amounts */
    public function remove(int $villageId, int $homeId, array $amounts): void
    {
        foreach (array_filter($amounts) as $unit => $amount) {
            // Bedingung und Abzug in einem Schritt: Der Bestand kann nie negativ werden.
            $changed = DB::table('village_units')
                ->where(['village_id' => $villageId, 'home_village_id' => $homeId, 'unit' => $unit])
                ->where('amount', '>=', $amount)
                ->decrement('amount', $amount);

            if ($changed !== 1) {
                throw new GameRuleException('So viele Truppen stehen hier nicht bereit.');
            }
        }
    }

    /**
     * Truppen eines Heimatdorfs an einem Standort.
     *
     * @return array<string, int>
     */
    public function at(int $villageId, int $homeId): array
    {
        return DB::table('village_units')
            ->where(['village_id' => $villageId, 'home_village_id' => $homeId])
            ->where('amount', '>', 0)
            ->pluck('amount', 'unit')->all();
    }

    /**
     * Alle Truppen an einem Standort, nach Heimatdorf getrennt.
     *
     * @return array<int, array<string, int>>
     */
    public function groupsAt(int $villageId): array
    {
        $groups = [];
        foreach (DB::table('village_units')->where('village_id', $villageId)->where('amount', '>', 0)->orderBy('id')->get() as $row) {
            $groups[$row->home_village_id][$row->unit] = $row->amount;
        }

        return $groups;
    }

    /**
     * Truppen des Dorfs, die gerade nicht daheim sind.
     *
     * @return array<string, int>
     */
    public function awayFrom(int $homeId): array
    {
        $away = [];
        foreach ([
            DB::table('village_units')->where('home_village_id', $homeId)->where('village_id', '<>', $homeId),
            DB::table('movement_units')->join('movements', 'movements.id', '=', 'movement_units.movement_id')
                ->where('movements.home_village_id', $homeId)->where('movements.status', OrderStatus::Active),
        ] as $query) {
            foreach ($query->groupBy('unit')->selectRaw('unit, sum(amount) as total')->pluck('total', 'unit') as $unit => $amount) {
                $away[$unit] = ($away[$unit] ?? 0) + (int) $amount;
            }
        }

        return array_filter($away);
    }

    /**
     * Alle Truppen je Heimatdorf, die Bevölkerung verbrauchen: daheim, auswärts,
     * unterwegs und noch in Ausbildung.
     *
     * @param  list<int>  $homeIds
     * @return array<int, array<string, int>> Dorf => Einheit => Anzahl
     */
    public function belongingToEach(array $homeIds): array
    {
        $sums = [
            DB::table('village_units')->whereIn('home_village_id', $homeIds)
                ->groupBy('home_village_id', 'unit')->selectRaw('home_village_id as home, unit, sum(amount) as total'),
            DB::table('movement_units')->join('movements', 'movements.id', '=', 'movement_units.movement_id')
                ->whereIn('movements.home_village_id', $homeIds)->where('movements.status', OrderStatus::Active)
                ->groupBy('home', 'unit')->selectRaw('movements.home_village_id as home, unit, sum(amount) as total'),
            DB::table('recruitment_orders')->whereIn('village_id', $homeIds)->where('status', OrderStatus::Active)
                ->groupBy('home', 'unit')->selectRaw('village_id as home, unit, sum(amount - completed) as total'),
        ];

        $total = [];
        foreach ($sums as $query) {
            foreach ($query->get() as $row) {
                $total[$row->home][$row->unit] = ($total[$row->home][$row->unit] ?? 0) + (int) $row->total;
            }
        }

        return $total;
    }

    /** @return array<string, int> */
    public function belongingTo(int $homeId): array
    {
        return $this->belongingToEach([$homeId])[$homeId] ?? [];
    }

    /**
     * Bevölkerung, die ein Dorf verbraucht: Truppen und Gebäude. Laufende
     * Bauaufträge zählen schon mit, wie Truppen in Ausbildung.
     *
     * @param  iterable<BuildOrder>|null  $queue  Bauschleife, falls schon geladen
     * @param  array<string, int>|null  $troops  aus belongingTo(), falls schon geladen
     */
    public function populationUsed(Village $village, ?iterable $queue = null, ?array $troops = null): int
    {
        return $this->rules->population($troops ?? $this->belongingTo($village->id))
            + $this->construction->totalPopulation($village->plannedLevels($queue ?? $village->buildQueue()));
    }
}
