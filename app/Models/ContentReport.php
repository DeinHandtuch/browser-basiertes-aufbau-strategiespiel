<?php

namespace App\Models;

use App\Enums\ReportSubject;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Meldung eines Spielers an die Spielleitung.
 *
 * @property int $id
 * @property ReportSubject $type
 * @property int|null $reported_id
 * @property int $reference_id
 * @property string|null $content Kopie des gemeldeten Texts
 * @property string $reason
 * @property CarbonImmutable|null $handled_at
 * @property CarbonImmutable $created_at
 */
class ContentReport extends Model
{
    const UPDATED_AT = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['type' => ReportSubject::class, 'handled_at' => 'immutable_datetime'];
    }

    /** Die gemeldete Nachricht oder der Beitrag, solange der Text noch dasteht. */
    public function item(): Message|ForumPost|null
    {
        $item = match ($this->type) {
            ReportSubject::Message => Message::find($this->reference_id),
            ReportSubject::Post => ForumPost::find($this->reference_id),
            ReportSubject::Player => null,
        };

        return $item?->isRemoved() ? null : $item;
    }

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reported(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_id');
    }
}
