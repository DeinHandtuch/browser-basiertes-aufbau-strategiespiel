<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\Unit;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $village_id
 * @property Unit $unit
 * @property int $amount
 * @property int $completed so viele stehen schon im Dorf
 * @property int $ms_per_unit
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $finishes_at
 * @property OrderStatus $status
 */
class RecruitmentOrder extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.v';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'unit' => Unit::class,
            'amount' => 'integer',
            'completed' => 'integer',
            'ms_per_unit' => 'integer',
            'starts_at' => 'immutable_datetime',
            'finishes_at' => 'immutable_datetime',
            'status' => OrderStatus::class,
        ];
    }

    /** So viele Einheiten sind bis zum Zeitpunkt fertig. */
    public function completedAt(CarbonInterface $time): int
    {
        $elapsed = $time->getTimestampMs() - $this->starts_at->getTimestampMs();

        return min($this->amount, max(0, intdiv($elapsed, $this->ms_per_unit)));
    }
}
