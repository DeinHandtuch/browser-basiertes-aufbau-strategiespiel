<?php

namespace Tests\Feature;

use App\Enums\Building;
use App\Game\Garrison;
use App\Models\User;
use App\Models\Village;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BuildingPageTest extends TestCase
{
    use RefreshDatabase;

    private function url(Village $village, Building $building): string
    {
        return "/spiel/dorf/{$village->id}/gebaeude/{$building->value}";
    }

    public function test_village_view_links_every_building(): void
    {
        $village = Village::factory()->withBuildings(['barracks' => 7])->create();
        $page = $this->actingAs($village->user)->get('/spiel')->assertOk()
            ->assertSee('aria-label="Kaserne, Stufe 7"', false)
            ->assertSee('aria-label="Residenz, nicht gebaut"', false);

        foreach (Building::cases() as $building) {
            $this->assertSame(in_array($building, [Building::Headquarters, Building::Storage, Building::Farm], true) ? 2 : 1, substr_count($page->getContent(), $this->url($village, $building).'"'), $building->value);
        }
    }

    public function test_every_building_page_opens_at_first_and_highest_level(): void
    {
        $new = Village::factory()->withBuildings()->create();
        $full = Village::factory()->withBuildings(array_map(fn (array $b): int => $b['max'], config('game.buildings')))->create(['user_id' => $new->user_id]);
        $this->actingAs($new->user);

        foreach (Building::cases() as $building) {
            $this->get($this->url($new, $building))->assertOk()->assertSee($building->description())->assertSee('Kommende Stufen');
            $this->get($this->url($full, $building))->assertOk()->assertDontSee('Kommende Stufen')
                ->assertSee($building === Building::Headquarters ? 'Vollständig ausgebaut: Hauptgebäude, ' : 'Höchste Stufe erreicht.');
        }
        $this->get($this->url($full, Building::Market))->assertSee('Zum Handel');
        $this->get($this->url($full, Building::Stable))->assertSee('Truppen ausbilden');
    }

    public function test_page_explains_effect_and_requirements(): void
    {
        $village = Village::factory()->withBuildings(['headquarters' => 3])->create();
        $this->actingAs($village->user);

        // 40 je Stunde, nächste Stufe 40 x 1,15
        $this->get($this->url($village, Building::Woodcutter))->assertSeeInOrder(['Holz pro Stunde', '40', '46']);
        $this->get($this->url($village, Building::Market))->assertSeeInOrder(['Hauptgebäude', 'Erfüllt', 'Lager', 'Fehlt noch', 'Residenz', 'ab Stufe 10'])
            ->assertSee('Benötigt Lager 2.');
        $this->get($this->url($village, Building::Barracks))->assertSeeInOrder(['Axtkämpfer ausbilden', 'ab Stufe 2']);
    }

    public function test_building_can_be_ordered_and_shows_progress(): void
    {
        $village = Village::factory()->withBuildings()->create(['wood' => 500_000, 'clay' => 500_000, 'iron' => 500_000]);
        $url = $this->url($village, Building::Farm);

        $this->actingAs($village->user)->get($url)->assertSee('Im Hauptgebäude ausbauen')->assertDontSee('Stufe 2 bauen')->assertDontSee('fertig in');
        // Gebaut wird nur im Hauptgebäude.
        $this->get('/spiel')->assertSee('Im Hauptgebäude bauen')->assertDontSee('Stufe 2 bauen');
        $this->get($this->url($village, Building::Headquarters))->assertSee('Stufe 2 bauen')->assertSee('Bauschleife (0 von 2)');
        $this->post("/spiel/dorf/{$village->id}/bauen", ['building' => 'farm', 'level' => 2])->assertRedirect($this->url($village, Building::Headquarters))->assertSessionHasNoErrors();
        $this->get($url)->assertSee('Ausbau auf Stufe 2 fertig in')->assertSee('Stufe 3');
        $this->get('/spiel')->assertSee('Bauernhof, Stufe 1, wird ausgebaut');
    }

    public function test_village_view_shows_all_troops_present(): void
    {
        $village = Village::factory()->withBuildings()->create();
        $friend = Village::factory()->withBuildings()->create();
        $this->actingAs($village->user)->get('/spiel')->assertSee('Keine Truppen im Dorf');

        app(Garrison::class)->add($village->id, $village->id, ['spearman' => 40, 'rider' => 12_345]);
        app(Garrison::class)->add($village->id, $friend->id, ['spearman' => 2]); // Unterstützung zählt mit
        app(Garrison::class)->add($friend->id, $village->id, ['axeman' => 9]);   // steht woanders

        $this->get('/spiel')->assertSee('Truppen im Dorf: 42 Speerträger, 12.345 Kavallerie"', false)->assertSee('12k')->assertDontSee('Axtkämpfer');
    }

    public function test_foreign_villages_and_unknown_buildings_are_hidden(): void
    {
        $village = Village::factory()->withBuildings()->create();

        $this->get($this->url($village, Building::Farm))->assertRedirect('/anmelden');
        $this->actingAs(User::factory()->create())->get($this->url($village, Building::Farm))->assertNotFound();
        $this->actingAs($village->user)->get("/spiel/dorf/{$village->id}/gebaeude/schloss")->assertNotFound();
    }
}
