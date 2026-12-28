<?php

namespace App\Models;

use App\Enums\TribeRole;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $world_id immer die des Stamms
 * @property int $tribe_id
 * @property int $user_id
 * @property TribeRole $role
 * @property CarbonImmutable $joined_at
 * @property Tribe $tribe
 * @property User $user
 */
class TribeMember extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['role' => TribeRole::class, 'joined_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Tribe, $this> */
    public function tribe(): BelongsTo
    {
        return $this->belongsTo(Tribe::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
