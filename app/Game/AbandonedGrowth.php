<?php

namespace App\Game;

use App\Enums\Building;
use App\Models\GameEvent;
use App\Models\Village;
use App\Models\World;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Verlassene Dörfer bauen sich langsam von selbst aus. Der Worker ruft das
 * regelmäßig auf. Stand er still, wird nichts nachgeholt.
 */
class AbandonedGrowth
{
    public function __construct(private readonly Construction $construction, private readonly TroopRules $troops) {}

    /** @return int Anzahl der Ausbauten */
    public function run(World $world, int $limit = 200): int
    {
        $seconds = $world->growthSeconds();
        if ($seconds === null) {
            return 0;
        }

        $before = now()->subSeconds($seconds);
        $ids = Village::where('world_id', $world->id)->whereNull('user_id')
            ->where(fn ($query) => $query->whereNull('grown_at')->orWhere('grown_at', '<=', $before))
            ->orderBy('grown_at')->limit($limit)->pluck('id');

        return $ids->filter(fn (int $id): bool => DB::transaction(fn (): bool => $this->grow($id), 3))->count();
    }

    private function grow(int $id): bool
    {
        $village = VillageLock::acquire([$id])[$id];
        $now = CarbonImmutable::now();

        // Inzwischen erobert, oder etwas Früheres muss erst noch passieren.
        if ($village->user_id !== null || app(Worlds::class)->current()->isFinished() || GameEvent::due($now)->exists()) {
            return false;
        }

        // Nach einer Kontolöschung kann noch ein Bauauftrag des alten Besitzers laufen.
        $building = $village->buildQueue()->isEmpty() ? $this->choose($village->levels()) : null;
        $village->settle($now);
        if ($building !== null) {
            $village->setLevel($building, $village->level($building) + 1);
        }
        $village->grown_at = $now;
        $village->save();

        return $building !== null;
    }

    /**
     * Zufällig, aber eher das, was noch am weitesten zurückliegt.
     *
     * @param  array<string, int>  $levels
     */
    private function choose(array $levels): ?Building
    {
        $free = $this->troops->populationCapacity($levels[Building::Farm->value]) - $this->construction->totalPopulation($levels);
        $chances = [];
        foreach (config('game.world.abandoned.growth.max') as $key => $max) {
            $building = Building::from($key);
            $missing = min($max, $building->maxLevel()) - $levels[$key];
            $needed = $this->construction->population($building, $levels[$key] + 1) - $this->construction->population($building, $levels[$key]);
            if ($missing > 0 && ($needed <= 0 || $needed <= $free) && $this->construction->missingRequirements($building, $levels) === []) {
                $chances[$key] = $missing;
            }
        }
        if ($chances === []) {
            return null;
        }

        $pick = random_int(1, array_sum($chances));
        foreach ($chances as $key => $chance) {
            $pick -= $chance;
            if ($pick <= 0) {
                break;
            }
        }

        return Building::from($key);
    }
}
