<?php

namespace App\Game\Events;

use App\Enums\OrderStatus;
use App\Models\GameEvent;
use App\Models\TradeTransport;
use Illuminate\Support\Collection;

/** Händler liefern ab. Für ihren Rückweg braucht es kein eigenes Ereignis. */
class TradeArrived implements EventHandler
{
    public function villageIds(GameEvent $event): array
    {
        return [TradeTransport::findOrFail($event->reference_id)->target_village_id];
    }

    public function handle(GameEvent $event, Collection $villages): void
    {
        $transport = TradeTransport::lockForUpdate()->findOrFail($event->reference_id);
        $target = $villages[$transport->target_village_id];

        $target->settle($event->due_at);
        $target->receive($transport->goods());
        $target->save();

        $transport->status = OrderStatus::Done;
        $transport->save();
    }
}
