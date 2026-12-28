<?php

namespace Tests\Unit;

use App\Game\Combat\CombatRules;
use Tests\TestCase;

class CombatRulesTest extends TestCase
{
    private function rules(): CombatRules
    {
        return new CombatRules(config('game.units'), config('game.combat'));
    }

    public function test_attacker_wins_and_loses_the_formula_share(): void
    {
        // A = 100 x 35 = 3500, D = 50 x 20 = 1000, Verluste (1000/3500)^1,5 = 15,27 %
        $result = $this->rules()->battle(['axeman' => 100], [1 => ['spearman' => 50]], 0);

        $this->assertTrue($result->won);
        $this->assertSame(['axeman' => 15], $result->attackersLost);
        $this->assertSame([1 => ['spearman' => 50]], $result->defendersLost);
    }

    public function test_defender_wins_and_loses_the_formula_share(): void
    {
        // A = 700, D = 100 x 45 = 4500, Verluste (700/4500)^1,5 = 6,14 %
        $result = $this->rules()->battle(['axeman' => 20], [1 => ['shieldbearer' => 100]], 0);

        $this->assertFalse($result->won);
        $this->assertSame(['axeman' => 20], $result->attackersLost);
        $this->assertSame([1 => ['shieldbearer' => 6]], $result->defendersLost);
    }

    public function test_wall_strengthens_defense(): void
    {
        // A = 3500. Ohne Wall D = 3000, mit Stufe 10 D = 4500
        $attack = ['axeman' => 100];
        $defense = [1 => ['spearman' => 150]];

        $this->assertTrue($this->rules()->battle($attack, $defense, 0)->won);
        $this->assertFalse($this->rules()->battle($attack, $defense, 10)->won);
    }

    public function test_tie_destroys_both_sides_but_village_holds(): void
    {
        // A = 4 x 35 = 140, D = 7 x 20 = 140
        $result = $this->rules()->battle(['axeman' => 4], [1 => ['spearman' => 7]], 0);

        $this->assertFalse($result->won);
        $this->assertSame(['axeman' => 4], $result->attackersLost);
        $this->assertSame([1 => ['spearman' => 7]], $result->defendersLost);
    }

    public function test_empty_village_costs_nothing(): void
    {
        $result = $this->rules()->battle(['axeman' => 1], [], 20);

        $this->assertTrue($result->won);
        $this->assertSame(['axeman' => 0], $result->attackersLost);
    }

    public function test_all_defending_groups_fight_together(): void
    {
        // Allein verlöre jede Gruppe, zusammen halten sie: D = 100 x 45 > 3500
        $result = $this->rules()->battle(['axeman' => 100], [1 => ['shieldbearer' => 50], 2 => ['shieldbearer' => 50]], 0);

        $this->assertFalse($result->won);
        $this->assertSame($result->defendersLost[1], $result->defendersLost[2]);
    }

    public function test_rams_damage_the_wall_before_the_battle_by_half_at_most(): void
    {
        $rules = $this->rules();

        $this->assertSame(10, $rules->wallAfterRams(10, 4));  // Stufe 10 braucht 4,7
        $this->assertSame(9, $rules->wallAfterRams(10, 5));
        $this->assertSame(5, $rules->wallAfterRams(10, 100_000));
        $this->assertSame(3, $rules->wallAfterRams(5, 100_000));
        $this->assertSame(0, $rules->wallAfterRams(0, 100));

        // Die gesenkte Stufe gilt schon in diesem Kampf: 3500 + 200 gegen 3000 x 1,25 oder 1,5
        $this->assertFalse($rules->battle(['axeman' => 107], [1 => ['spearman' => 150]], 10)->won);
        $this->assertTrue($rules->battle(['axeman' => 107, 'ram' => 100], [1 => ['spearman' => 150]], 10)->won);
    }

    public function test_loot_is_limited_by_carry_and_hideout(): void
    {
        $rules = $this->rules();
        $stock = ['wood' => 1000, 'clay' => 500, 'iron' => 100];

        // Alles passt
        $this->assertSame($stock, $rules->loot($stock, 0, ['rider' => 100]));
        // Versteck 1 schützt je 150
        $this->assertSame(['wood' => 850, 'clay' => 350, 'iron' => 0], $rules->loot($stock, 1, ['rider' => 100]));
        // Tragkraft 160 von 1600, im Verhältnis verteilt
        $this->assertSame(['wood' => 100, 'clay' => 50, 'iron' => 10], $rules->loot($stock, 0, ['rider' => 2]));
        // Wer nichts trägt, nimmt nichts mit
        $this->assertSame(['wood' => 0, 'clay' => 0, 'iron' => 0], $rules->loot($stock, 0, ['ram' => 5]));
    }

    public function test_loot_uses_capacity_fully_and_never_exceeds_stock(): void
    {
        mt_srand(42);
        for ($i = 0; $i < 500; $i++) {
            $stock = ['wood' => mt_rand(0, 300), 'clay' => mt_rand(0, 300), 'iron' => mt_rand(0, 300)];
            $spearmen = mt_rand(0, 40);
            $loot = $this->rules()->loot($stock, 0, ['spearman' => $spearmen]);

            $this->assertSame(min(array_sum($stock), $spearmen * 25), array_sum($loot));
            foreach ($stock as $resource => $amount) {
                $this->assertLessThanOrEqual($amount, $loot[$resource]);
            }
        }
    }

    public function test_scout_losses(): void
    {
        $this->assertSame(0, $this->rules()->scoutsLost(5, 0));
        $this->assertSame(35, $this->rules()->scoutsLost(100, 50)); // 0,5^1,5
        $this->assertSame(5, $this->rules()->scoutsLost(5, 5));
        $this->assertSame(5, $this->rules()->scoutsLost(5, 50));
    }
}
