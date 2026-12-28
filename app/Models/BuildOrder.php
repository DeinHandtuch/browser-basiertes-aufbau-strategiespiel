<?php

namespace App\Models;

use App\Enums\Building;
use App\Enums\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $village_id
 * @property Building $building
 * @property int $target_level
 * @property int $wood bezahlte Kosten in ganzen Einheiten
 * @property int $clay
 * @property int $iron
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $finishes_at
 * @property OrderStatus $status
 */
class BuildOrder extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.v';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'building' => Building::class,
            'target_level' => 'integer',
            'wood' => 'integer',
            'clay' => 'integer',
            'iron' => 'integer',
            'starts_at' => 'immutable_datetime',
            'finishes_at' => 'immutable_datetime',
            'status' => OrderStatus::class,
        ];
    }
}
