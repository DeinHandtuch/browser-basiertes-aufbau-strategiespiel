<?php

namespace Tests\Feature;

use App\Enums\Unit;
use App\Game\Combat\CombatRules;
use App\Game\Combat\Simulator;
use App\Game\Garrison;
use App\Models\Village;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SimulatorTest extends TestCase
{
    use RefreshDatabase;

    private Village $village;

    protected function setUp(): void
    {
        parent::setUp();
        $this->village = Village::factory()->withBuildings()->create();
        $this->actingAs($this->village->user);
    }

    public function test_page_replaces_the_market_in_the_menu(): void
    {
        app(Garrison::class)->add($this->village->id, $this->village->id, ['axeman' => 1234]);
        $this->get('/spiel/simulator')->assertOk()->assertSee('alle 1.234')->assertSee('Hier siehst du')
            ->assertSee('>Simulator', false)->assertDontSee('>Markt<', false);
        $this->get('/spiel/markt')->assertOk();
    }

    public function test_simulation_shows_the_result_and_changes_nothing(): void
    {
        // 100 x 35 = 3500 gegen 100 x 20 x 1,25 = 2500
        $this->get('/spiel/simulator?a[axeman]=100&d[spearman]=100&wall=5')->assertOk()
            ->assertSee('Der Angreifer gewinnt')->assertSee('Angriff 3.500 gegen Verteidigung 2.500 mit Wall')
            ->assertSee('So viele hätten gereicht')->assertSeeInOrder(['Axtkämpfer', '100', '60']);
        $this->get('/spiel/simulator?a[axeman]=71&d[spearman]=100&wall=5')->assertSee('Der Verteidiger gewinnt')->assertSee('So viele brauchst du');
        $this->get('/spiel/simulator?a[scout]=10&d[scout]=20')->assertSee('Kein Späher kommt zurück.');
        $this->get('/spiel/simulator?d[spearman]=100')->assertOk()->assertSee('Mit nur einer Einheit')->assertDontSee('gewinnt</h2>', false);
        foreach (['movements', 'reports', 'game_events', 'village_troops'] as $table) {
            if (\Schema::hasTable($table)) {
                $this->assertDatabaseCount($table, 0);
            }
        }
    }

    public function test_recommended_amounts_are_the_smallest_that_win(): void
    {
        $rules = app(CombatRules::class);
        $simulator = app(Simulator::class);
        foreach ([[['axeman' => 50, 'ram' => 20], ['spearman' => 400, 'shieldbearer' => 90], 12], [['rider' => 5000], ['spearman' => 33], 0], [['axeman' => 1], [], 7]] as [$attackers, $defenders, $wall]) {
            $result = $simulator->run($attackers, $defenders, $wall);
            $this->assertTrue($rules->battle($result['mixture'], [$defenders], $wall)->won);
            $rams = array_intersect_key($attackers, ['ram' => 0]);
            foreach ($result['needed'] as $unit => ['win' => $win, 'cheap' => $cheap]) {
                $battle = fn (int $amount) => $rules->battle([...$rams, $unit => $amount], [$defenders], $wall);
                $this->assertTrue($battle($win)->won, Unit::from($unit)->label());
                $this->assertFalse($win > 1 && $battle($win - 1)->won);
                $this->assertLessThanOrEqual((int) ceil($cheap * 0.1), $battle($cheap)->attackersLost[$unit]);
            }
        }
    }

    public function test_nonsense_never_breaks_the_page(): void
    {
        foreach (['a=x&d[]=3', 'a[axeman]=-5&wall=-1', 'a[axeman][x]=1', 'a[drache]=5', 'wall=abc'] as $query) {
            $this->get("/spiel/simulator?{$query}")->assertOk()->assertSee('Hier siehst du');
        }
        $this->get('/spiel/simulator?a[governor]=99999999999&d[ram]=99999999999&a[ram]=1&wall=999')->assertOk()->assertSee('value="10000000"', false)->assertSee('value="20"', false);
        $this->get('/spiel/simulator?a[axeman]="><script>')->assertOk()->assertDontSee('"><script>', false);
    }
}
