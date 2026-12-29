<?php

namespace Tests\Feature;

use App\Game\WorldMap;
use App\Models\User;
use App\Models\Village;
use App\Models\World;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MapTest extends TestCase
{
    use RefreshDatabase;

    private Village $home;

    protected function setUp(): void
    {
        parent::setUp();
        $this->home = Village::factory()->withBuildings()->create(['name' => 'Heimat', 'x' => 100, 'y' => 200]);
        $this->actingAs($this->home->user);
    }

    public function test_distance_is_a_straight_line(): void
    {
        $this->assertSame(5.0, WorldMap::distance(10, 10, 13, 14));
        $this->assertSame(5.0, WorldMap::distance(13, 14, 10, 10));
        $this->assertSame(0.0, WorldMap::distance(7, 7, 7, 7));
        $this->assertEqualsWithDelta(705.69, WorldMap::distance(0, 0, 499, 499), 0.01);
    }

    public function test_map_starts_at_home_and_shows_only_the_section(): void
    {
        Village::factory()->create(['name' => 'Am Rand', 'x' => 106, 'y' => 194, 'user_id' => null]);
        Village::factory()->create(['name' => 'Zu weit', 'x' => 107, 'y' => 200]);

        $this->get('/spiel/karte')->assertOk()
            ->assertViewHas('x', 100)->assertViewHas('y', 200)
            ->assertSee('Heimat')
            ->assertSee('Am Rand')
            ->assertSee('8,5') // Wurzel aus 72
            ->assertDontSee('Zu weit');
    }

    /** @return array<string, array{string, int, int}> */
    public static function coordinates(): array
    {
        return [
            'gültig' => ['x=300&y=20', 300, 20],
            'Ecke' => ['x=0&y=499', 0, 499],
            'außerhalb' => ['x=-5&y=9999', 0, 499],
            'Text' => ['x=abc&y=1;drop table', 100, 200],
            'Liste' => ['x[]=1&y[]=2', 100, 200],
            'riesig' => ['x=99999999999999999999&y=5', 100, 5],
        ];
    }

    #[DataProvider('coordinates')]
    public function test_coordinates_are_checked(string $query, int $x, int $y): void
    {
        $this->get("/spiel/karte?{$query}")->assertOk()->assertViewHas('x', $x)->assertViewHas('y', $y);
    }

    public function test_corner_shows_void_outside_of_the_world(): void
    {
        // Um 0|0 liegen von 13 x 13 Feldern nur 7 x 7 auf der Karte.
        $html = $this->get('/spiel/karte?x=0&y=0')->assertOk()->getContent();

        $this->assertSame(169 - 49, substr_count($html, 'tile void'));
    }

    public function test_overview_and_data_cover_the_whole_world_only(): void
    {
        $far = Village::factory()->create(['name' => 'Fern <b>', 'x' => 480, 'y' => 3, 'points' => 11_999, 'wood' => 987_654_000]);
        $empty = Village::factory()->create(['user_id' => null, 'x' => 7, 'y' => 8, 'points' => 24_000]);
        $world = World::forceCreate(['name' => 'Andere', 'speed' => 1, 'abandoned_speed' => 1, 'is_open' => false]);
        Village::factory()->create(['world_id' => $world->id, 'x' => 333, 'y' => 444]);

        $this->get('/spiel/karte')->assertOk()->assertSee('M100 200h0')->assertSee('M480 3h0')->assertSee('M7 8h0')
            ->assertSee('allen 3 Dörfern')->assertDontSee('M333 444h0')->assertDontSee('Nach Norden');

        $this->getJson('/spiel/karte/doerfer')->assertOk()->assertExactJson([
            [$this->home->id, 100, 200, 'own', 'Heimat', 0],
            [$far->id, 480, 3, 'foreign', 'Fern <b>', 0],
            [$empty->id, 7, 8, 'abandoned', $empty->name, 2],
        ]);
        $this->get('/spiel/karte?x=7&y=8')->assertSee('tile village abandoned stage-2', false)->assertSee('ab 48.000');
        $this->assertSame([0, 1, 3, 4, 4], array_map(WorldMap::stage(...), [0, 12_000, 47_999, 48_000, 90_000]));
        $this->get('/spiel/karte/umkreis?x=480&y=3')->assertOk()->assertSee('Fern <b>')->assertDontSee('Heimat</a>', false)->assertDontSee('<html', false);
    }

    public function test_village_page_shows_public_facts_only(): void
    {
        $foreign = Village::factory()->withBuildings()->create(['name' => 'Fremd', 'x' => 103, 'y' => 204, 'wood' => 987_654_000, 'points' => 42]);
        $this->protect($foreign->user, now()->addDay());

        $this->get("/spiel/karte/dorf/{$foreign->id}")->assertOk()
            ->assertSee($foreign->user->name)
            ->assertSee('5,0 Felder')
            ->assertSee('Anfängerschutz')
            ->assertDontSee('987')
            ->assertDontSee($foreign->user->email)
            ->assertDontSee('Dorf öffnen');
    }

    public function test_own_and_abandoned_village_pages(): void
    {
        $abandoned = Village::factory()->create(['user_id' => null, 'x' => 1, 'y' => 1]);

        $this->get("/spiel/karte/dorf/{$this->home->id}")->assertOk()->assertSee('Dorf öffnen')->assertDontSee('Entfernung');
        $this->get("/spiel/karte/dorf/{$abandoned->id}")->assertOk()->assertSee('Niemand');
        $this->get('/spiel/karte/dorf/999999')->assertNotFound();
    }

    public function test_map_requires_login(): void
    {
        $this->app['auth']->logout();

        $this->get('/spiel/karte')->assertRedirect('/anmelden');
    }

    public function test_map_needs_few_queries_even_when_full(): void
    {
        $user = User::factory()->create();
        for ($i = 0; $i < 60; $i++) {
            Village::factory()->create(['user_id' => $i % 2 ? $user->id : null, 'x' => 95 + $i % 10, 'y' => 201 + intdiv($i, 10)]);
        }
        $this->app['db']->enableQueryLog();

        $this->get('/spiel/karte')->assertOk();

        $this->assertLessThan(19, count($this->app['db']->getQueryLog()));
    }
}
