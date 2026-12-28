<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $tribe_id
 * @property int|null $user_id
 * @property string $title
 * @property bool $pinned
 * @property bool $closed
 * @property int $last_post_id
 */
class ForumThread extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['pinned' => 'boolean', 'closed' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<ForumPost, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(ForumPost::class);
    }

    /** @return BelongsTo<ForumPost, $this> */
    public function lastPost(): BelongsTo
    {
        return $this->belongsTo(ForumPost::class, 'last_post_id');
    }
}
