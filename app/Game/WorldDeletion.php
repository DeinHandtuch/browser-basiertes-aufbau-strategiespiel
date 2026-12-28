<?php

namespace App\Game;

use App\Enums\EventType;
use App\Exceptions\GameRuleException;
use App\Game\Events\EventProcessor;
use App\Models\GameEvent;
use App\Models\Village;
use App\Models\World;
use Illuminate\Support\Facades\DB;

/**
 * Löscht eine Welt mit allem, was darin steht: Dörfer, Truppen, Stämme und
 * Berichte. Konten, Freunde und Nachrichten bleiben.
 */
class WorldDeletion
{
    public function __construct(private readonly EventProcessor $events) {}

    /** @return int Anzahl der Spieler, die dort ein Dorf hatten oder haben */
    public function delete(int $worldId): int
    {
        // Solange darf kein Ereignis laufen, dem sonst das Dorf abhandenkäme.
        return $this->events->paused(fn (): int => DB::transaction(function () use ($worldId): int {
            // Alle Welten sperren, damit nicht zwei Admins die letzten beiden löschen.
            $worlds = World::oldest('id')->lockForUpdate()->get();
            $world = $worlds->find($worldId) ?? abort(404);
            if ($worlds->count() === 1) {
                throw new GameRuleException('Die letzte Welt lässt sich nicht löschen. Lege zuerst eine neue an.');
            }
            // Laufende Aktionen abwarten. Neue finden danach kein Dorf mehr.
            Village::where('world_id', $worldId)->orderBy('id')->lockForUpdate()->pluck('id');

            // Ereignisse hängen an keinem Fremdschlüssel, den Rest löscht die Datenbank mit.
            foreach (GameEvent::ORDERS as [$type, $table, $column]) {
                GameEvent::where('type', $type)->whereIn('reference_id', DB::table($table)->select("{$table}.id")
                    ->join('villages', 'villages.id', '=', "{$table}.{$column}")->where('villages.world_id', $worldId))->delete();
            }

            GameEvent::where('type', EventType::WorldEnded)->where('reference_id', $worldId)->delete();

            $players = $world->players()->count();
            $world->delete();

            return $players;
        }, 3));
    }
}
