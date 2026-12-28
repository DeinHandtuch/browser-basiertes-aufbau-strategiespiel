<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tribe_id
 * @property int $user_id
 * @property Tribe $tribe
 * @property User $user
 */
class TribeInvitation extends Model
{
    const UPDATED_AT = null;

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
