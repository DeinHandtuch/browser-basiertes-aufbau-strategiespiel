<?php

namespace App\Game\Events;

use App\Game\Victory\Goals;
use App\Models\GameEvent;
use Illuminate\Support\Collection;

/** Die Haltezeit oder die Zeitrunde ist abgelaufen. */
class WorldEnded implements EventHandler
{
    public function __construct(private readonly Goals $goals) {}

    /** Goals sperrt selbst: erst die Welt, dann alle ihre Dörfer. */
    public function villageIds(GameEvent $event): array
    {
        return [];
    }

    public function handle(GameEvent $event, Collection $villages): void
    {
        $this->goals->end($event->reference_id, $event->due_at);
    }
}
