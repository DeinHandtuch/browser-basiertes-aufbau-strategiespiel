<?php

namespace App\Game\Events;

use App\Enums\OrderStatus;
use App\Models\BuildOrder;
use App\Models\GameEvent;
use Illuminate\Support\Collection;

class BuildFinished implements EventHandler
{
    public function villageIds(GameEvent $event): array
    {
        return [BuildOrder::findOrFail($event->reference_id)->village_id];
    }

    public function handle(GameEvent $event, Collection $villages): void
    {
        $order = BuildOrder::lockForUpdate()->findOrFail($event->reference_id);
        $village = $villages[$order->village_id];

        // Erst mit den alten Stufen abrechnen, dann die neue Stufe eintragen.
        $village->settle($event->due_at);

        // Rammböcke können den Wall inzwischen beschädigt haben. Dann bringt
        // der Auftrag eine Stufe mehr als jetzt und nicht die alte Höhe zurück.
        $village->setLevel($order->building, min($order->target_level, $village->level($order->building) + 1));
        $village->save();

        $order->status = OrderStatus::Done;
        $order->save();
    }
}
