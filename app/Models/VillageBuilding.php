<?php

namespace App\Models;

use App\Enums\Building;
use Illuminate\Database\Eloquent\Model;

/**
 * Ausbaustufe eines Gebäudes. Fehlt die Zeile, ist die Stufe 0.
 *
 * @property Building $building
 * @property int $level
 */
class VillageBuilding extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['building' => Building::class, 'level' => 'integer'];
    }
}
