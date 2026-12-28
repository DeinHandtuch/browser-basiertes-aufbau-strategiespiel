<?php

namespace App\Game\Events;

use App\Models\GameEvent;
use App\Models\Village;
use Illuminate\Support\Collection;

interface EventHandler
{
    /**
     * Alle Dörfer, die das Ereignis verändert. Sie werden vorab gesperrt.
     *
     * @return list<int>
     */
    public function villageIds(GameEvent $event): array;

    /**
     * Führt das Ereignis aus. Läuft in einer Transaktion. Maßgeblich ist
     * $event->due_at und nicht die aktuelle Uhrzeit.
     *
     * @param  Collection<int, Village>  $villages  gesperrte Dörfer nach ID
     */
    public function handle(GameEvent $event, Collection $villages): void;
}
