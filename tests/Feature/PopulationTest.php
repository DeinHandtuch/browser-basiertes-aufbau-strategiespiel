<?php

namespace Tests\Feature;

use App\Enums\Building;
use App\Game\AbandonedGrowth;
use App\Game\Construction;
use App\Game\Garrison;
use App\Game\TroopRules;
use App\Models\BuildOrder;
use App\Models\Village;
use App\Models\World;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Gebäude und Truppen teilen sich die Bevölkerung eines Dorfs. */
class PopulationTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, int> $levels */
    private function village(array $levels = [], int $stock = 100_000_000): Village
    {
        $village = Village::factory()->withBuildings($levels)->create(['wood' => $stock, 'clay' => $stock, 'iron' => $stock]);
        $this->actingAs($village->user);

        return $village;
    }

    /** @return array<string, int> */
    private function full(): array
    {
        return array_map(fn (array $building): int => $building['max'], config('game.buildings'));
    }

    public function test_a_finished_village_uses_10000_and_leaves_14000_for_troops(): void
    {
        $village = $this->village($this->full());
        $this->get("/spiel/dorf/{$village->id}")->assertOk()->assertSee('10.000 / 24.000');
        $this->get("/spiel/dorf/{$village->id}/truppen")->assertOk()->assertSee('10.000 / 24.000');

        // Dieselbe Anzeige bei jedem Gebäude und beim Handel
        foreach (array_keys($this->full()) as $building) {
            $this->get("/spiel/dorf/{$village->id}/gebaeude/{$building}")->assertOk()->assertSee('10.000 / 24.000');
        }
        $this->get("/spiel/dorf/{$village->id}/markt")->assertOk()->assertSee('10.000 / 24.000')->assertSee('Händler');

        $recruit = fn (int $amount) => $this->from('/spiel')->post("/spiel/dorf/{$village->id}/rekrutieren", ['unit' => 'spearman', 'amount' => $amount]);
        config(['game.units.spearman.cost' => ['wood' => 1, 'clay' => 1, 'iron' => 1], 'game.troops.max_per_order' => 50_000]);
        $recruit(14_001)->assertSessionHasErrors(['game' => 'Dein Bauernhof kann so viele Truppen nicht ernähren.']);
        $recruit(14_000)->assertSessionHasNoErrors();
    }

    public function test_building_needs_free_population(): void
    {
        $village = $this->village(['headquarters' => 10, 'farm' => 5, 'storage' => 20]);
        $construction = app(Construction::class);
        $needed = $construction->population(Building::Headquarters, 11) - $construction->population(Building::Headquarters, 10);
        $this->assertGreaterThan(1, $needed);
        $free = app(TroopRules::class)->populationCapacity(5) - app(Garrison::class)->populationUsed($village);
        app(Garrison::class)->add($village->id, $village->id, ['spearman' => $free - $needed + 1]);

        $build = fn (string $building, int $level) => $this->from('/spiel')->post("/spiel/dorf/{$village->id}/bauen", ['building' => $building, 'level' => $level]);
        $build('headquarters', 11)->assertSessionHasErrors(['game' => 'Dein Bauernhof ernährt nicht genug Bevölkerung.']);
        $this->get("/spiel/dorf/{$village->id}/gebaeude/headquarters")->assertOk()->assertSee('Dein Bauernhof ernährt nicht genug Bevölkerung.')->assertSee('Verbraucht Bevölkerung');

        app(Garrison::class)->remove($village->id, $village->id, ['spearman' => 1]);
        $build('headquarters', 11)->assertSessionHasNoErrors();
        // Der laufende Auftrag zählt schon mit, für Truppen wie für Gebäude.
        $this->from('/spiel')->post("/spiel/dorf/{$village->id}/rekrutieren", ['unit' => 'spearman', 'amount' => 1])->assertSessionHasErrors('game');
        $capacity = app(TroopRules::class)->populationCapacity(5);
        $this->assertSame($capacity, app(Garrison::class)->populationUsed($village->fresh()));
        $this->get('/spiel/doerfer')->assertSee("{$capacity} / {$capacity}");

        // Abbrechen gibt die Bevölkerung wieder frei.
        $this->post("/spiel/dorf/{$village->id}/bauauftrag/".BuildOrder::sole()->id.'/abbrechen')->assertSessionHasNoErrors();
        $this->assertSame($capacity - $needed, app(Garrison::class)->populationUsed($village->fresh()));
    }

    /** Dörfer von vor der Umstellung können zu viel Bevölkerung haben. */
    public function test_an_overfull_village_can_still_extend_farm_and_storage(): void
    {
        $village = $this->village(['farm' => 1, 'storage' => 10]);
        app(Garrison::class)->add($village->id, $village->id, ['spearman' => 5000]);

        $this->get("/spiel/dorf/{$village->id}")->assertOk()->assertSee('5.012 / 240');
        $this->get("/spiel/dorf/{$village->id}/truppen")->assertOk();
        foreach (['farm' => 2, 'storage' => 11] as $building => $level) {
            $this->post("/spiel/dorf/{$village->id}/bauen", ['building' => $building, 'level' => $level])->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('build_orders', 2);
    }

    public function test_abandoned_villages_never_outgrow_their_farm(): void
    {
        $village = Village::factory()->withBuildings(['farm' => 1])->create(['user_id' => null, 'grown_at' => null]);
        $world = World::sole();
        for ($i = 0; $i < 400; $i++) {
            $before = $village->fresh()->levels();
            Village::whereKey($village->id)->update(['grown_at' => null]);
            app(AbandonedGrowth::class)->run($world);
            $now = $village->fresh();
            $this->assertLessThanOrEqual(app(TroopRules::class)->populationCapacity($now->level(Building::Farm)), app(Garrison::class)->populationUsed($now));
            if ($now->levels() === $before) {
                break;
            }
        }
        // Am Ende ist trotzdem alles so weit ausgebaut wie vorgesehen.
        foreach (config('game.world.abandoned.growth.max') as $building => $max) {
            $this->assertSame($max, $now->level(Building::from($building)), $building);
        }
    }
}
