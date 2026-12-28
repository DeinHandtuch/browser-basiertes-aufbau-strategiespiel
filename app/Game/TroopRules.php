<?php

namespace App\Game;

use App\Enums\Unit;
use Closure;

/**
 * Reine Rechenregeln für Truppen, ohne Datenbank.
 */
final readonly class TroopRules
{
    /**
     * @param  array<string, array<string, mixed>>  $units  config/game/units.php
     * @param  array<string, mixed>  $rules  config/game/troops.php
     * @param  float|Closure  $speed  Tempo der Ausbildung
     * @param  float|Closure  $travelSpeed  Tempo unterwegs
     */
    public function __construct(private array $units, private array $rules, private float|Closure $speed, private float|Closure $travelSpeed) {}

    private function speed(): float
    {
        return $this->speed instanceof Closure ? ($this->speed)() : $this->speed;
    }

    private function travelSpeed(): float
    {
        return $this->travelSpeed instanceof Closure ? ($this->travelSpeed)() : $this->travelSpeed;
    }

    /** @return array{wood: int, clay: int, iron: int} */
    public function cost(Unit $unit, int $amount): array
    {
        return array_map(fn (int $base): int => $base * $amount, $this->units[$unit->value]['cost']);
    }

    /** Ausbildungszeit einer Einheit in Millisekunden. */
    public function trainingMs(Unit $unit, int $buildingLevel): int
    {
        $extraLevels = max(0, $buildingLevel - $this->units[$unit->value]['level']);

        return max(1, (int) round(
            $this->units[$unit->value]['seconds'] * 1000 * $this->rules['training_factor'] ** $extraLevels / $this->speed(),
        ));
    }

    /**
     * Laufzeit = Entfernung x Tempo der langsamsten Einheit, in Millisekunden.
     *
     * @param  array<string, int>  $amounts  Einheit => Anzahl
     */
    public function travelMs(float $distance, array $amounts): int
    {
        $slowest = max(array_map(
            fn (string $unit): int => $this->units[$unit]['minutes_per_field'],
            array_keys(array_filter($amounts)),
        ));

        return max(1, (int) round($distance * $slowest * 60_000 / $this->travelSpeed()));
    }

    /** @param  array<string, int>  $amounts */
    public function population(array $amounts): int
    {
        $sum = 0;
        foreach ($amounts as $unit => $amount) {
            $sum += $this->units[$unit]['population'] * $amount;
        }

        return $sum;
    }

    /** So viele Plätze bietet ein Bauernhof. */
    public function populationCapacity(int $farmLevel): int
    {
        ['base' => $base, 'growth' => $growth] = $this->rules['population'];

        return $farmLevel < 1 ? 0 : (int) round($base * $growth ** ($farmLevel - 1));
    }

    /** So lange nach dem Abmarsch ist ein Rückruf möglich. */
    public function recallMs(): int
    {
        return (int) round($this->rules['recall_minutes'] * 60_000 / $this->travelSpeed());
    }
}
