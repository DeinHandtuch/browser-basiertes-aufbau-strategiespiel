<?php

namespace App\Models;

use App\Enums\WorldGoal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Eine gewonnene Welt. Der Eintrag bleibt, wenn die Welt gelöscht wird.
 *
 * @property int $id
 * @property int|null $world_id
 * @property string $world_name
 * @property WorldGoal $goal
 * @property int|null $user_id
 * @property string|null $tribe_name null, wenn ein einzelner Spieler gewonnen hat
 * @property string|null $tribe_tag
 * @property int $villages
 * @property int $points
 * @property CarbonImmutable $won_at
 * @property User|null $user
 */
class Victory extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['goal' => WorldGoal::class, 'villages' => 'integer', 'points' => 'integer', 'won_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Alle, die mitgewonnen haben. @return BelongsToMany<User, $this> */
    public function winners(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'victory_user');
    }

    public function winnerName(): string
    {
        return $this->tribe_name !== null ? "{$this->tribe_name} [{$this->tribe_tag}]" : ($this->user->name ?? 'Gelöschter Spieler');
    }
}
