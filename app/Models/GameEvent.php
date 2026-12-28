<?php

namespace App\Models;

use App\Enums\EventStatus;
use App\Enums\EventType;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Etwas, das zu einem festen Zeitpunkt passiert.
 *
 * @property int $id
 * @property EventType $type
 * @property int $reference_id z. B. die ID des Bauauftrags
 * @property CarbonImmutable $due_at
 * @property EventStatus $status
 * @property int $attempts
 */
class GameEvent extends Model
{
    /** Aufträge, die zu Ereignissen gehören: Art, Tabelle und das Dorf, das sie erteilt hat. */
    public const array ORDERS = [
        [EventType::BuildFinished, 'build_orders', 'village_id'],
        [EventType::RecruitmentFinished, 'recruitment_orders', 'village_id'],
        [EventType::TroopsArrived, 'movements', 'home_village_id'],
        [EventType::TradeArrived, 'trade_transports', 'origin_village_id'],
    ];

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.v';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => EventType::class,
            'status' => EventStatus::class,
            'due_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
            'attempts' => 'integer',
        ];
    }

    public static function schedule(EventType $type, int $referenceId, CarbonInterface $dueAt): self
    {
        return self::forceCreate([
            'type' => $type,
            'reference_id' => $referenceId,
            'due_at' => $dueAt,
            'status' => EventStatus::Pending,
        ]);
    }

    public static function reschedule(EventType $type, int $referenceId, CarbonInterface $dueAt): void
    {
        self::where('type', $type)->where('reference_id', $referenceId)->where('status', EventStatus::Pending)
            ->update(['due_at' => $dueAt->format('Y-m-d H:i:s.v')]);
    }

    public static function cancel(EventType $type, int $referenceId): void
    {
        self::where('type', $type)
            ->where('reference_id', $referenceId)
            ->where('status', EventStatus::Pending)
            ->update(['status' => EventStatus::Cancelled]);
    }

    /**
     * Offene Ereignisse bis zu einem Zeitpunkt, streng chronologisch.
     *
     * @return Builder<self>
     */
    public static function due(CarbonInterface $until): Builder
    {
        return self::where('status', EventStatus::Pending)
            // Ausdrücklich mit Millisekunden, Laravel würde sie sonst abschneiden.
            ->where('due_at', '<=', $until->format('Y-m-d H:i:s.v'))
            ->orderBy('due_at')
            ->orderBy('id');
    }
}
