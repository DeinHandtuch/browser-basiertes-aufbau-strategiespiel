<?php

namespace Tests\Unit;

use App\Enums\Unit;
use App\Game\TroopRules;
use Tests\TestCase;

class TroopRulesTest extends TestCase
{
    private function rules(float $speed = 1, float $travelSpeed = 1): TroopRules
    {
        return new TroopRules(config('game.units'), config('game.troops'), $speed, $travelSpeed);
    }

    public function test_every_unit_is_configured_with_the_given_values(): void
    {
        $expected = [ // Angriff, Verteidigung, Minuten pro Feld, Tragkraft, Bevölkerung
            'spearman' => [10, 20, 18, 25, 1],
            'axeman' => [35, 10, 18, 10, 1],
            'shieldbearer' => [20, 45, 22, 15, 1],
            'scout' => [0, 2, 9, 0, 2],
            'rider' => [120, 40, 10, 80, 4],
            'ram' => [2, 20, 30, 0, 5],
            'governor' => [30, 100, 35, 0, 100],
        ];

        $this->assertSame(array_column(Unit::cases(), 'value'), array_keys(config('game.units')));
        foreach (Unit::cases() as $unit) {
            $this->assertSame($expected[$unit->value], array_map($unit->stat(...), ['attack', 'defense', 'minutes_per_field', 'carry', 'population']));
        }
    }

    public function test_slowest_unit_sets_the_pace(): void
    {
        $minute = 60_000;

        $this->assertSame(50 * $minute, $this->rules()->travelMs(5, ['rider' => 10]));
        $this->assertSame(150 * $minute, $this->rules()->travelMs(5, ['rider' => 10, 'ram' => 1]));
        // Einheiten mit Anzahl 0 bremsen nicht
        $this->assertSame(50 * $minute, $this->rules()->travelMs(5, ['rider' => 10, 'ram' => 0]));
        $this->assertSame($minute / 2, $this->rules(1, 100)->travelMs(5, ['rider' => 1]));
        // Das Tempo der Welt ändert nichts am Marsch.
        $this->assertSame(50 * $minute, $this->rules(100)->travelMs(5, ['rider' => 1]));
        $this->assertSame((int) round(sqrt(2) * 18 * $minute), $this->rules()->travelMs(sqrt(2), ['spearman' => 1]));
    }

    public function test_training_gets_faster_above_the_required_level(): void
    {
        $this->assertSame(600_000, $this->rules()->trainingMs(Unit::Shieldbearer, 3));
        $this->assertSame(570_000, $this->rules()->trainingMs(Unit::Shieldbearer, 4));
        $this->assertSame(6_000, $this->rules(100)->trainingMs(Unit::Shieldbearer, 3));
    }

    public function test_population_and_cost(): void
    {
        $this->assertSame(240, $this->rules()->populationCapacity(1));
        $this->assertSame(281, $this->rules()->populationCapacity(2));
        $this->assertSame(24_000, $this->rules()->populationCapacity(30));
        $this->assertSame(0, $this->rules()->populationCapacity(0));
        $this->assertSame(3 + 8 + 100, $this->rules()->population(['spearman' => 3, 'rider' => 2, 'governor' => 1]));
        $this->assertSame(['wood' => 450, 'clay' => 200, 'iron' => 250], $this->rules()->cost(Unit::Spearman, 10));
    }
}
