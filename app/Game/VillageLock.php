<?php

namespace App\Game;

use App\Models\Village;
use Illuminate\Support\Collection;

class VillageLock
{
    /**
     * Sperrt Dörfer bis zum Ende der Transaktion, immer in aufsteigender
     * Reihenfolge. So können sich zwei Aktionen nicht gegenseitig blockieren.
     * Von da an gilt die Welt des ersten Dorfs.
     *
     * @param  list<int>  $ids
     * @return Collection<int, Village> nach ID
     */
    public static function acquire(array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }
        sort($ids);

        // Erst alle sperren, dann weiterlesen: Ein normales Lesen dazwischen legt
        // den Lesestand fest, und MariaDB bricht ab, wenn sich ein später
        // gesperrtes Dorf seitdem geändert hat.
        $villages = collect($ids)->unique()->mapWithKeys(
            fn (int $id): array => [$id => Village::lockForUpdate()->findOrFail($id)],
        );
        // Erst mit der Sperre lesen: Ein Admin kann gerade das Tempo geändert haben.
        app(Worlds::class)->forget();
        app(Worlds::class)->use($villages->first()->world_id);
        $villages->each(fn (Village $village) => $village->load('buildings'));

        return $villages;
    }
}
