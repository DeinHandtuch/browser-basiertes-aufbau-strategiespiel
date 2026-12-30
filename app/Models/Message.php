<?php

namespace App\Models;

use App\Models\Concerns\RemovableText;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $conversation_id
 * @property int|null $user_id
 * @property string $body reiner Text, nie HTML
 * @property CarbonImmutable $created_at
 */
class Message extends Model
{
    use RemovableText;

    const UPDATED_AT = null;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
