<?php

namespace App\Game;

use App\Enums\Building;
use Closure;

/**
 * Reine Rechenregeln fürs Bauen, ohne Datenbank.
 */
final readonly class Construction
{
    /**
     * @param  array<string, array<string, mixed>>  $buildings  config/game/buildings.php
     * @param  array<string, int|float>  $rules  config/game/construction.php
     */
    public function __construct(private array $buildings, private array $rules, private float|Closure $speed) {}

    private function speed(): float
    {
        return $this->speed instanceof Closure ? ($this->speed)() : $this->speed;
    }

    /** @return array{wood: int, clay: int, iron: int} */
    public function cost(Building $building, int $level): array
    {
        $factor = $this->rules['cost_growth'] ** ($level - 1);

        return array_map(fn (int $base): int => (int) round($base * $factor), $this->buildings[$building->value]['cost']);
    }

    /** Bauzeit in Millisekunden. */
    public function duration(Building $building, int $level, int $headquartersLevel): int
    {
        $ms = $this->buildings[$building->value]['seconds'] * 1000
            * $this->rules['time_growth'] ** ($level - 1)
            * $this->rules['headquarters_factor'] ** max(0, $headquartersLevel - 1)
            / $this->speed();

        return max(1, (int) round($ms));
    }

    /**
     * Voraussetzungen, die noch fehlen.
     *
     * @param  array<string, int>  $levels
     * @return array<string, int> Gebäude => nötige Stufe
     */
    public function missingRequirements(Building $building, array $levels): array
    {
        return array_filter(
            $this->buildings[$building->value]['requires'],
            fn (int $level, string $required): bool => ($levels[$required] ?? 0) < $level,
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /** Bevölkerung, die ein Gebäude auf dieser Stufe insgesamt braucht. */
    public function population(Building $building, int $level): int
    {
        ['population' => $full, 'max' => $max] = $this->buildings[$building->value];
        $curve = $this->rules['population_curve'];

        return (int) round($full * ($curve ** ($level / $max) - 1) / ($curve - 1));
    }

    /** @param  array<string, int>  $levels */
    public function totalPopulation(array $levels): int
    {
        return array_sum(array_map(fn (string $key, int $level): int => $this->population(Building::from($key), $level), array_keys($levels), $levels));
    }

    /**
     * Punkte eines Dorfs: der Anteil der verbauten Rohstoffe an einem voll
     * ausgebauten Dorf.
     *
     * @param  array<string, int>  $levels
     */
    public function points(array $levels): int
    {
        $full = $this->spent(array_map(fn (array $building): int => $building['max'], $this->buildings));

        return intdiv($this->spent($levels) * $this->rules['max_points'], $full);
    }

    /** @param  array<string, int>  $levels */
    private function spent(array $levels): int
    {
        $spent = 0;
        foreach ($levels as $key => $level) {
            for ($i = 1; $i <= $level; $i++) {
                $spent += array_sum($this->cost(Building::from($key), $i));
            }
        }

        return $spent;
    }
}
