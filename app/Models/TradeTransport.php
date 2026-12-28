<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Händler auf dem Weg zu einem Dorf und danach leer zurück.
 *
 * @property int $id
 * @property int $origin_village_id
 * @property int $target_village_id
 * @property int $wood
 * @property int $clay
 * @property int $iron
 * @property int $merchants
 * @property CarbonImmutable $arrives_at
 * @property CarbonImmutable $returns_at
 * @property OrderStatus $status Active bis zur Lieferung
 */
class TradeTransport extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.v';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'wood' => 'integer', 'clay' => 'integer', 'iron' => 'integer', 'merchants' => 'integer',
            'departs_at' => 'immutable_datetime', 'arrives_at' => 'immutable_datetime', 'returns_at' => 'immutable_datetime',
            'status' => OrderStatus::class,
        ];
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
    public function goods(): array
    {
        return ['wood' => $this->wood, 'clay' => $this->clay, 'iron' => $this->iron];
    }
}
