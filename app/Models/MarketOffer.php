<?php

namespace App\Models;

use App\Enums\Resource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ein Angebot besteht aus gleichen Paketen, die einzeln verkauft werden.
 *
 * @property int $id
 * @property int $village_id
 * @property \BackedEnum $sell_resource ein Wert von App\Enums\Resource
 * @property int $sell_amount je Paket
 * @property \BackedEnum $buy_resource ein Wert von App\Enums\Resource
 * @property int $buy_amount je Paket
 * @property int $lots noch verfügbare Pakete
 * @property int $merchants_per_lot
 */
class MarketOffer extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.v';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'sell_resource' => Resource::class, 'buy_resource' => Resource::class,
            'sell_amount' => 'integer', 'buy_amount' => 'integer', 'lots' => 'integer', 'merchants_per_lot' => 'integer',
        ];
    }

    /** @return BelongsTo<Village, $this> */
    public function village(): BelongsTo
    {
        return $this->belongsTo(Village::class);
    }
}
