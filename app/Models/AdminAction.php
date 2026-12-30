<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Protokoll der Spielleitung. Einträge werden nie geändert, löschen können sie nur Admins.
 *
 * @property string $action
 * @property string|null $details
 * @property CarbonImmutable $created_at
 */
class AdminAction extends Model
{
    const UPDATED_AT = null;

    public static function log(?User $by, string $action, ?User $target = null, ?string $details = null): void
    {
        self::forceCreate([
            'user_id' => $by?->id, 'target_id' => $target?->id,
            'action' => $action, 'details' => $details === null ? null : mb_substr($details, 0, 500),
        ]);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_id');
    }
}
