<?php

namespace Tests\Feature;

use App\Game\Garrison;
use App\Models\User;
use App\Models\Village;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Zwischen eigenen Dörfern wechseln, ohne die Aufgabe zu verlieren. */
class VillageSwitchTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Village $a;

    private Village $b;

    private Village $c;

    private Village $enemy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        [$this->a, $this->b, $this->c] = array_map(fn (int $i): Village => Village::factory()->withBuildings(['market' => 5])
            ->create(['user_id' => $this->user->id, 'name' => "Dorf {$i}", 'x' => 100 + $i, 'y' => 200]), [1, 2, 3]);
        $this->enemy = Village::factory()->create(['name' => 'Feindburg', 'x' => 150, 'y' => 250]);
        $this->actingAs($this->user);
    }

    public function test_sending_troops_keeps_the_target(): void
    {
        app(Garrison::class)->add($this->b->id, $this->b->id, ['axeman' => 37]);

        $this->get("/spiel/dorf/{$this->a->id}/senden/{$this->enemy->id}")->assertOk()->assertSee('(150|250)')->assertDontSee('alle 37')
            ->assertSee("/spiel/dorf/{$this->b->id}/senden/{$this->enemy->id}\"", false)
            ->assertSee("/spiel/dorf/{$this->c->id}/senden/{$this->enemy->id}\"", false);
        $this->get("/spiel/dorf/{$this->b->id}/senden/{$this->enemy->id}")->assertOk()->assertSee('(150|250)')->assertSee('alle 37');
        // Die Karte rechnet danach vom gewählten Dorf aus.
        $this->get('/spiel/karte')->assertSee('gemessen von Dorf 2.');
    }

    public function test_an_own_target_is_skipped(): void
    {
        $this->get("/spiel/dorf/{$this->a->id}/senden/{$this->b->id}")->assertOk()
            ->assertSee("/spiel/dorf/{$this->c->id}/senden/{$this->b->id}\"", false)
            ->assertDontSee("/spiel/dorf/{$this->b->id}/senden/", false)
            ->assertSee('Alle Dörfer (3)');
    }

    public function test_map_and_simulator_switch_the_village(): void
    {
        $this->get("/spiel/karte?dorf={$this->b->id}")->assertOk()->assertSee('data-x="102"', false)->assertSee("?dorf={$this->c->id}\"", false);
        $this->get('/spiel/karte/umkreis')->assertSee('gemessen von Dorf 2.');

        app(Garrison::class)->add($this->c->id, $this->c->id, ['axeman' => 41]);
        $this->get('/spiel/simulator?a[axeman]=7&d[spearman]=9&wall=3')->assertOk()->assertDontSee('alle 41')
            ->assertSee(e(route('simulator', ['dorf' => $this->c->id, 'a' => ['axeman' => 7], 'd' => ['spearman' => 9], 'wall' => 3])), false);
        $this->get("/spiel/simulator?dorf={$this->c->id}&a[axeman]=7")->assertSee('alle 41')->assertSee('value="7"', false);

        // Fremde Dörfer und Unsinn ändern nichts.
        foreach ([$this->enemy->id, 'x', '999999999999999999999', '-1', ''] as $id) {
            $this->get('/spiel/simulator?dorf='.$id)->assertOk()->assertSee('alle 41');
        }
        $this->get('/spiel/simulator?dorf[]=1')->assertOk()->assertSee('alle 41');
    }

    public function test_market_lists_own_villages_as_destinations(): void
    {
        $this->get("/spiel/dorf/{$this->a->id}/markt")->assertOk()
            ->assertSeeInOrder(['data-destinations', '<option value="102|200">Dorf 2 (102|200)</option>', '<option value="103|200">'], false)
            ->assertDontSee('<option value="101|200">', false)->assertDontSee('<option value="150|250">', false);

        // Wer nur ein Dorf hat, bekommt keine leere Liste.
        $single = Village::factory()->withBuildings(['market' => 1])->create();
        $this->actingAs($single->user)->get("/spiel/dorf/{$single->id}/markt")->assertOk()->assertDontSee('data-destinations', false);
    }
}
