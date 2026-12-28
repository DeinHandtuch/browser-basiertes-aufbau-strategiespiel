<?php

namespace App\Models;

use App\Enums\MovementType;
use App\Enums\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Truppen unterwegs. Alle Einheiten einer Bewegung haben dasselbe Heimatdorf.
 *
 * @property int $id
 * @property MovementType $type
 * @property int $home_village_id
 * @property int $origin_village_id
 * @property int $target_village_id
 * @property int $wood Beute in ganzen Einheiten
 * @property int $clay
 * @property int $iron
 * @property CarbonImmutable $departs_at
 * @property CarbonImmutable $arrives_at
 * @property OrderStatus $status
 * @property Collection<int, MovementUnit> $units
 */
class Movement extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.v';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => MovementType::class,
            'wood' => 'integer',
            'clay' => 'integer',
            'iron' => 'integer',
            'departs_at' => 'immutable_datetime',
            'arrives_at' => 'immutable_datetime',
            'status' => OrderStatus::class,
        ];
    }

    /** @return HasMany<MovementUnit, $this> */
    public function units(): HasMany
    {
        return $this->hasMany(MovementUnit::class);
    }

    /** @return BelongsTo<Village, $this> */
    public function origin(): BelongsTo
    {
        return $this->belongsTo(Village::class, 'origin_village_id');
    }

    /** @return BelongsTo<Village, $this> */
    public function target(): BelongsTo
    {
        return $this->belongsTo(Village::class, 'target_village_id');
    }

    /** @return array<string, int> */
    public function amounts(): array
    {
        return $this->units->pluck('amount', 'unit')->all();
    }
}
