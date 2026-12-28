<?php

namespace App\Models;

use App\Enums\ReportType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Was bei einem Kampf geschah, als feste Momentaufnahme mit allen Namen.
 *
 * Achtung: data enthält auch Geheimes. Was ein Empfänger sehen darf,
 * entscheidet ReportRecipient::visible().
 *
 * @property int $id
 * @property ReportType $type
 * @property array<string, mixed> $data
 * @property CarbonImmutable $occurred_at
 */
class Report extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.v';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['type' => ReportType::class, 'data' => 'array', 'occurred_at' => 'immutable_datetime'];
    }
}
