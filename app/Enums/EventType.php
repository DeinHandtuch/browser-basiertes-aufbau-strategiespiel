<?php

namespace App\Enums;

use App\Game\Events\BuildFinished;
use App\Game\Events\EventHandler;
use App\Game\Events\RecruitmentFinished;
use App\Game\Events\TradeArrived;
use App\Game\Events\TroopsArrived;
use App\Game\Events\WorldEnded;

enum EventType: string
{
    case BuildFinished = 'build_finished';
    case RecruitmentFinished = 'recruitment_finished';
    case TroopsArrived = 'troops_arrived';
    case TradeArrived = 'trade_arrived';
    case WorldEnded = 'world_ended';

    /** @return class-string<EventHandler> */
    public function handler(): string
    {
        return match ($this) {
            self::BuildFinished => BuildFinished::class,
            self::RecruitmentFinished => RecruitmentFinished::class,
            self::TroopsArrived => TroopsArrived::class,
            self::TradeArrived => TradeArrived::class,
            self::WorldEnded => WorldEnded::class,
        };
    }
}
