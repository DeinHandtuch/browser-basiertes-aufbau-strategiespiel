<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Teilnahme eines Spielers an einer Welt.
 *
 * @property int $id
 * @property int $world_id
 * @property int $user_id
 * @property CarbonImmutable|null $protected_until
 * @property string|null $description Profiltext
 * @property World $world
 * @property ProfileImage|null $image
 */
class WorldPlayer extends Model
{
    /** Lädt das Profilbild ohne die Bilddaten. */
    public const string IMAGE = 'image:id,world_player_id,version';

    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['protected_until' => 'immutable_datetime', 'joined_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<World, $this> */
    public function world(): BelongsTo
    {
        return $this->belongsTo(World::class);
    }

    /** @return HasOne<ProfileImage, $this> */
    public function image(): HasOne
    {
        return $this->hasOne(ProfileImage::class);
    }
}
