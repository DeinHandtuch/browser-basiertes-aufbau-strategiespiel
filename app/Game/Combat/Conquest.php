<?php

namespace App\Game\Combat;

use App\Enums\EventType;
use App\Enums\OrderStatus;
use App\Game\Trade\Market;
use App\Models\BuildOrder;
use App\Models\GameEvent;
use App\Models\Movement;
use App\Models\RecruitmentOrder;
use App\Models\Village;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class Conquest
{
    public function __construct(private readonly Market $market) {}

    /**
     * Ein Statthalter wirbt um das Dorf.
     *
     * @return bool ob die Zustimmung auf 0 gefallen ist
     */
    public function persuade(Village $target): bool
    {
        $rules = config('game.combat.loyalty');
        $target->loyalty = max(0, $target->loyalty - random_int($rules['drop_min'], $rules['drop_max']));

        return $target->loyalty === 0;
    }

    /**
     * Übergibt das Dorf. Gebäude und Rohstoffe bleiben, alles Übrige des alten
     * Besitzers verfällt: laufende Aufträge und sämtliche Truppen des Dorfs.
     */
    public function takeOver(Village $village, int $newOwnerId, CarbonImmutable $time): void
    {
        foreach ([
            [BuildOrder::where('village_id', $village->id), EventType::BuildFinished],
            [RecruitmentOrder::where('village_id', $village->id), EventType::RecruitmentFinished],
            [Movement::where('home_village_id', $village->id), EventType::TroopsArrived],
        ] as [$query, $event]) {
            foreach ($query->where('status', OrderStatus::Active)->get() as $order) {
                $order->status = OrderStatus::Cancelled;
                $order->save();
                GameEvent::cancel($event, $order->id);
            }
        }
        DB::table('village_units')->where('home_village_id', $village->id)->delete();

        $this->market->withdrawAll($village);

        $village->user_id = $newOwnerId;
        $village->loyalty = config('game.combat.loyalty.after_conquest');
        $village->loyalty_at = $time;
    }
}
