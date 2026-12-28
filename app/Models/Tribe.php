<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $world_id
 * @property string $name
 * @property string $tag Kürzel
 * @property string|null $description
 */
class Tribe extends Model
{
    /** @return HasMany<TribeMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(TribeMember::class);
    }

    /** @return HasMany<TribeInvitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(TribeInvitation::class);
    }

    /** @return HasMany<ForumThread, $this> */
    public function threads(): HasMany
    {
        return $this->hasMany(ForumThread::class);
    }
}
