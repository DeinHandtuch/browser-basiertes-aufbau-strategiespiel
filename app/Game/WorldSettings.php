<?php

namespace App\Game;

use App\Game\Events\EventProcessor;
use App\Models\GameEvent;
use App\Models\Village;
use App\Models\World;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Ändert die Einstellungen einer laufenden Welt. */
class WorldSettings
{
    public function __construct(private readonly EventProcessor $events, private readonly Worlds $worlds) {}

    /** @param  array<string, mixed>  $data */
    public function update(int $worldId, array $data): World
    {
        // Rückstände noch mit den alten Werten nachholen.
        $this->events->processDue(now());

        // Solange darf kein Ereignis laufen, das noch mit den alten Werten rechnet.
        return $this->events->paused(fn (): World => DB::transaction(function () use ($worldId, $data): World {
            $world = World::lockForUpdate()->findOrFail($worldId);
            $world->mustRun();
            $this->worlds->forget();

            $newSpeed = (float) $data['speed'] !== $world->speed;
            $newLoyalty = (float) $data['loyalty_per_hour'] !== $world->loyalty_per_hour;
            if ($newSpeed || $newLoyalty) {
                $this->settleVillages($worldId, $newSpeed, $newLoyalty);
            }

            $world->forceFill($data)->save();
            $this->worlds->forget();

            return $world;
        }, 3));
    }

    /**
     * Rohstoffe und Zustimmung werden aus der vergangenen Zeit berechnet. Den
     * Stand festhalten, sonst gälten neue Werte auch für die Vergangenheit.
     */
    private function settleVillages(int $worldId, bool $resources, bool $loyalty): void
    {
        // Über den Primärschlüssel, damit die Sperren wie überall nach ID aufsteigen.
        $villages = Village::where('world_id', $worldId)->forceIndex('primary')->orderBy('id')->lockForUpdate()->with('buildings')->get();

        // Ist gerade noch etwas fällig geworden, nur bis dahin abrechnen: Dieses
        // Ereignis muss den Stand zu seinem Zeitpunkt noch vorfinden.
        $now = CarbonImmutable::now();
        $time = GameEvent::due($now)->first()->due_at ?? $now;

        foreach ($villages as $village) {
            // Ein eben erst gegründetes Dorf kann schon weiter sein.
            if ($resources && $village->resources_at->lessThan($time)) {
                $village->settleResources($time);
            }
            if ($loyalty) {
                $village->forceFill(['loyalty' => $village->loyaltyAt($time), 'loyalty_at' => $time]);
            }
            $village->save();
        }
    }
}
