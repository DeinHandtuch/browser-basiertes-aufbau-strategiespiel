<?php

namespace App\Models;

use App\Support\BrowserInfo;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ein Anschluss und Browser, den ein Spieler an einem Tag benutzt hat.
 *
 * @property int $user_id
 * @property string|null $ip
 * @property string|null $agent
 * @property CarbonImmutable|null $seen_at zuletzt an diesem Tag
 */
class PlayerLogin extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['seen_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function browser(): BrowserInfo
    {
        return BrowserInfo::from($this->agent);
    }
}
