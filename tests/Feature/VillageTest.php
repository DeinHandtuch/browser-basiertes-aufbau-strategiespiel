<?php

namespace Tests\Feature;

use App\Enums\Building;
use App\Enums\Resource;
use App\Game\VillageFounder;
use App\Models\User;
use App\Models\Village;
use App\Models\World;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class VillageTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_visit_founds_exactly_one_village(): void
    {
        $user = User::factory()->create(['name' => 'Gustav']);

        $this->actingAs($user)->get('/spiel')->assertOk()->assertSee('Dorf von Gustav');
        $this->actingAs($user)->get('/spiel')->assertOk();

        $village = Village::sole();
        $this->assertSame($user->id, $village->user_id);
        $this->assertSame(500_000, $village->wood);
        $this->assertSame(10, $village->points);
        foreach (Building::cases() as $building) {
            $this->assertSame($building->startLevel(), $village->level($building), $building->value);
        }
    }

    public function test_every_building_is_configured(): void
    {
        $this->assertSame(array_column(Building::cases(), 'value'), array_keys(config('game.buildings')));
    }

    public function test_villages_start_near_the_center_on_different_fields(): void
    {
        $founder = app(VillageFounder::class);
        User::factory(30)->create()->each(fn (User $user) => $founder->ensureVillage($user));

        $villages = Village::all();
        $this->assertCount(30, $villages->unique(fn (Village $v) => "{$v->x}|{$v->y}"));
        foreach ($villages as $village) {
            $this->assertLessThan(30, hypot($village->x - 249.5, $village->y - 249.5));
        }
    }

    public function test_small_world_fills_up_completely_and_then_refuses(): void
    {
        config(['game.world.size' => 3]);
        $founder = app(VillageFounder::class);

        User::factory(9)->create()->each(fn (User $user) => $founder->ensureVillage($user));
        $this->assertSame([0, 2, 0, 2], [Village::min('x'), Village::max('x'), Village::min('y'), Village::max('y')]);

        $this->expectException(RuntimeException::class);
        $founder->ensureVillage(User::factory()->create());
    }

    public function test_abandoned_villages_grow_with_the_number_of_players(): void
    {
        config(['game.world.abandoned.initial' => 5]);
        World::sole()->forceFill(['abandoned_per_player' => 2])->save();
        $founder = app(VillageFounder::class);

        $this->assertSame(5, $founder->replenishAbandoned());
        $this->assertSame(0, $founder->replenishAbandoned());

        User::factory(3)->create()->each(fn (User $user) => $founder->ensureVillage($user));
        $this->assertSame(6, $founder->replenishAbandoned());

        foreach (Village::with('buildings')->whereNull('user_id')->get() as $village) {
            $this->assertSame('Verlassenes Dorf', $village->name);
            $this->assertGreaterThanOrEqual(10, $village->points);
            foreach (config('game.world.abandoned.levels') as $building => [$min, $max]) {
                $this->assertContains($village->level(Building::from($building)), range($min, $max));
            }
        }
    }

    public function test_abandoned_villages_leave_room_for_players(): void
    {
        config(['game.world.size' => 10, 'game.world.settlement_density' => 0.2]);

        $this->assertSame(20, app(VillageFounder::class)->replenishAbandoned());
        $this->assertSame(0, app(VillageFounder::class)->replenishAbandoned());
    }

    public function test_unverified_player_gets_no_village(): void
    {
        $this->actingAs(User::factory()->unverified()->create())->get('/spiel');

        $this->assertDatabaseCount('villages', 0);
    }

    public function test_page_shows_calculated_resources(): void
    {
        Carbon::setTestNow('2026-05-01 12:00:00.000');
        $village = Village::factory()->withBuildings(['woodcutter' => 10])->create(['wood' => 100_000]);

        Carbon::setTestNow('2026-05-01 14:00:00.000');
        $this->actingAs($village->user)->get("/spiel/dorf/{$village->id}")
            ->assertOk()
            ->assertSee('data-milli="382000"', false)  // 100 + 2 x 141
            ->assertSee('data-milli="80000"', false);  // 2 x 40

        // Ansehen allein schreibt nichts in die Datenbank.
        $this->assertSame(100_000, $village->fresh()->wood);
    }

    public function test_foreign_and_abandoned_villages_are_hidden(): void
    {
        $foreign = Village::factory()->withBuildings()->create();
        $abandoned = Village::factory()->withBuildings()->create(['user_id' => null]);
        $this->actingAs(User::factory()->create());

        $this->get("/spiel/dorf/{$foreign->id}")->assertNotFound();
        $this->get("/spiel/dorf/{$abandoned->id}")->assertNotFound();
        $this->get('/spiel/dorf/999999')->assertNotFound();
    }

    public function test_settling_stores_exact_state_with_milliseconds(): void
    {
        Carbon::setTestNow('2026-05-01 12:00:00.250');
        $village = Village::factory()->withBuildings()->create();

        $village->settle(Carbon::parse('2026-05-01 12:00:09.250'));
        $village->save();

        $fresh = $village->fresh();
        $this->assertSame([100, 100, 100], [$fresh->wood, $fresh->clay, $fresh->iron]); // 9 s x 40/Std = 0,1
        $this->assertSame('12:00:09.250', $fresh->resources_at->format('H:i:s.v'));
    }

    public function test_upgrade_applies_only_from_its_moment_on(): void
    {
        Carbon::setTestNow('2026-05-01 12:00:00');
        $village = Village::factory()->withBuildings()->create();

        // Nach einer Stunde wird der Holzfäller auf Stufe 10 gesetzt.
        $village->settle(Carbon::parse('2026-05-01 13:00:00'));
        $village->buildings->firstWhere('building', Building::Woodcutter)->level = 10;

        $this->assertSame(181_000, $village->stockAt(Resource::Wood, Carbon::parse('2026-05-01 14:00:00')));
    }

    public function test_settling_backwards_is_refused(): void
    {
        $village = Village::factory()->withBuildings()->create();

        $this->expectException(LogicException::class);
        $village->settle(now()->subMinute());
    }
}
