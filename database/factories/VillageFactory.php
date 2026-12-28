<?php

namespace Database\Factories;

use App\Enums\Building;
use App\Game\Worlds;
use App\Models\User;
use App\Models\Village;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Village>
 */
class VillageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'world_id' => fn (): int => app(Worlds::class)->id(),
            'user_id' => User::factory(),
            'name' => 'Testdorf',
            'x' => fake()->unique()->numberBetween(0, 499),
            'y' => fake()->numberBetween(0, 499),
            'wood' => 0,
            'clay' => 0,
            'iron' => 0,
            'resources_at' => now(),
            'loyalty_at' => now(),
        ];
    }

    /**
     * Legt Gebäude an, ohne Angabe die eines Startdorfs.
     *
     * @param  array<string, int>  $levels  z. B. ['woodcutter' => 5]
     */
    public function withBuildings(array $levels = []): static
    {
        return $this->afterCreating(function (Village $village) use ($levels): void {
            foreach (Building::cases() as $building) {
                $level = $levels[$building->value] ?? $building->startLevel();
                if ($level > 0) {
                    $village->buildings()->forceCreate(['building' => $building, 'level' => $level]);
                }
            }
        });
    }
}
