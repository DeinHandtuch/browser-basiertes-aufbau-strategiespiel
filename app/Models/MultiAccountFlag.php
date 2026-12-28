<?php

namespace App\Models;

use App\Enums\FlagStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hinweis, dass zwei Konten derselben Person gehören könnten.
 *
 * @property int $id
 * @property int $user_a_id
 * @property int $user_b_id
 * @property int $score
 * @property array{days: int, browser_days: int, from_a: int, from_b: int} $evidence
 * @property FlagStatus $status
 * @property User $userA
 * @property User $userB
 */
class MultiAccountFlag extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['evidence' => 'array', 'status' => FlagStatus::class, 'decided_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function userA(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_a_id');
    }

    /** @return BelongsTo<User, $this> */
    public function userB(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_b_id');
    }
}
