<?php

namespace Tests\Unit;

use App\Enums\Building;
use App\Game\Construction;
use App\Game\Economy;
use Tests\TestCase;

class ConstructionTest extends TestCase
{
    /** Eigene Zahlen, damit Balancing-Änderungen die Formeltests nicht brechen. */
    private function construction(float $speed = 1): Construction
    {
        return new Construction([
            'woodcutter' => ['max' => 2, 'cost' => ['wood' => 100, 'clay' => 60, 'iron' => 10], 'seconds' => 1000, 'population' => 100, 'requires' => []],
            'barracks' => ['max' => 1, 'cost' => ['wood' => 1, 'clay' => 1, 'iron' => 1], 'seconds' => 1, 'population' => 7, 'requires' => ['headquarters' => 3, 'farm' => 2]],
        ], [
            'cost_growth' => 1.25, 'time_growth' => 1.2, 'headquarters_factor' => 0.95, 'max_points' => 1000, 'population_curve' => 9,
        ], $speed);
    }

    public function test_cost_formula(): void
    {
        $this->assertSame(['wood' => 100, 'clay' => 60, 'iron' => 10], $this->construction()->cost(Building::Woodcutter, 1));
        $this->assertSame(['wood' => 156, 'clay' => 94, 'iron' => 16], $this->construction()->cost(Building::Woodcutter, 3));
    }

    public function test_duration_formula(): void
    {
        $this->assertSame(1_000_000, $this->construction()->duration(Building::Woodcutter, 1, 1));
        $this->assertSame(1_440_000, $this->construction()->duration(Building::Woodcutter, 3, 1));
        $this->assertSame(1_299_600, $this->construction()->duration(Building::Woodcutter, 3, 3)); // x 0,95²
        $this->assertSame(10_000, $this->construction(100)->duration(Building::Woodcutter, 1, 1));
    }

    public function test_missing_requirements(): void
    {
        $construction = $this->construction();

        $this->assertSame(['headquarters' => 3, 'farm' => 2], $construction->missingRequirements(Building::Barracks, []));
        $this->assertSame(['farm' => 2], $construction->missingRequirements(Building::Barracks, ['headquarters' => 5, 'farm' => 1]));
        $this->assertSame([], $construction->missingRequirements(Building::Barracks, ['headquarters' => 3, 'farm' => 2]));
    }

    public function test_population_formula(): void
    {
        $construction = $this->construction();
        $this->assertSame([0, 25, 100], array_map(fn (int $level): int => $construction->population(Building::Woodcutter, $level), [0, 1, 2]));
        $this->assertSame(107, $construction->totalPopulation(['woodcutter' => 2, 'barracks' => 1]));
    }

    public function test_a_finished_village_needs_exactly_10000_population(): void
    {
        $construction = app(Construction::class);
        $full = 0;
        foreach (Building::cases() as $building) {
            $full += $construction->population($building, $building->maxLevel());
            for ($level = 1; $level <= $building->maxLevel(); $level++) {
                $this->assertGreaterThanOrEqual($construction->population($building, $level - 1), $construction->population($building, $level));
            }
        }
        $this->assertSame(10_000, $full);
        // Hof und Lager brauchen keine, sonst käme ein volles Dorf nicht mehr weiter.
        $this->assertSame([0, 0], [$construction->population(Building::Farm, 30), $construction->population(Building::Storage, 30)]);
    }

    public function test_points_count_all_levels(): void
    {
        // 170 + 213 (125 + 75 + 13) von insgesamt 386 Rohstoffen
        $this->assertSame(992, $this->construction()->points(['woodcutter' => 2]));
        $this->assertSame(440, $this->construction()->points(['woodcutter' => 1]));
        $this->assertSame(1000, $this->construction()->points(['woodcutter' => 2, 'barracks' => 1]));
        $this->assertSame(0, $this->construction()->points(['woodcutter' => 0]));
    }

    public function test_a_finished_village_has_exactly_48000_points(): void
    {
        $levels = [];
        foreach (Building::cases() as $building) {
            $levels[$building->value] = $building->maxLevel();
        }
        $this->assertSame(48_000, app(Construction::class)->points($levels));

        $levels['hideout']--;
        $this->assertLessThan(48_000, app(Construction::class)->points($levels));
    }

    /** Das echte Balancing darf niemanden in eine Sackgasse führen. */
    public function test_every_level_fits_into_a_reachable_storage(): void
    {
        $construction = app(Construction::class);
        $economy = app(Economy::class);

        for ($level = 1; $level < Building::Storage->maxLevel(); $level++) {
            $this->assertLessThanOrEqual(
                $economy->storageCapacity($level),
                max($construction->cost(Building::Storage, $level + 1)),
                'Lager Stufe '.($level + 1),
            );
        }

        $largest = $economy->storageCapacity(Building::Storage->maxLevel());
        foreach (Building::cases() as $building) {
            $this->assertLessThanOrEqual($largest, max($construction->cost($building, $building->maxLevel())), $building->value);
        }
    }

    public function test_requirements_are_reachable(): void
    {
        $built = [];
        do {
            $before = count($built);
            foreach (Building::cases() as $building) {
                if (app(Construction::class)->missingRequirements($building, $built) === []) {
                    $built[$building->value] = $building->maxLevel();
                }
            }
        } while (count($built) > $before);

        $this->assertCount(count(Building::cases()), $built);
    }
}
