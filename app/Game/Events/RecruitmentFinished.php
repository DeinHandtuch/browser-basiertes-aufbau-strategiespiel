<?php

namespace App\Game\Events;

use App\Models\GameEvent;
use App\Models\RecruitmentOrder;
use Illuminate\Support\Collection;

class RecruitmentFinished implements EventHandler
{
    public function villageIds(GameEvent $event): array
    {
        return [RecruitmentOrder::findOrFail($event->reference_id)->village_id];
    }

    public function handle(GameEvent $event, Collection $villages): void
    {
        // Das Abrechnen stellt auch die fertigen Einheiten ins Dorf.
        $village = $villages->first();
        $village->settle($event->due_at);
        $village->save();
    }
}
