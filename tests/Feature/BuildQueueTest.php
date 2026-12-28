<?php

namespace Tests\Feature;

use App\Enums\Building;
use App\Enums\EventStatus;
use App\Enums\OrderStatus;
use App\Enums\Resource;
use App\Game\Events\EventProcessor;
use App\Models\BuildOrder;
use App\Models\GameEvent;
use App\Models\User;
use App\Models\Village;
use App\Support\Daylight;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class BuildQueueTest extends TestCase
{
    use RefreshDatabase;

    private Village $village;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-05-01 12:00:00.000');
        config([
            'game.buildings.woodcutter.cost' => ['wood' => 80, 'clay' => 40, 'iron' => 8],
            'game.buildings.woodcutter.seconds' => 1000,
            'game.buildings.headquarters.cost' => ['wood' => 80, 'clay' => 80, 'iron' => 80],
            'game.buildings.headquarters.seconds' => 1000,
        ]);
        $this->village = $this->village();
    }

    /** @param array<string, int> $levels */
    private function village(array $levels = [], int $stock = 1_000_000): Village
    {
        $village = Village::factory()->withBuildings($levels)->create(['wood' => $stock, 'clay' => $stock, 'iron' => $stock]);
        $this->actingAs($village->user);

        return $village;
    }

    private function build(string $building, int $level): TestResponse
    {
        return $this->from('/spiel')->post("/spiel/dorf/{$this->village->id}/bauen", ['building' => $building, 'level' => $level]);
    }

    private function cancel(BuildOrder $order): TestResponse
    {
        return $this->from('/spiel')->post("/spiel/dorf/{$this->village->id}/bauauftrag/{$order->id}/abbrechen");
    }

    private function assertRefused(TestResponse $response, string $message): void
    {
        $response->assertRedirect()->assertSessionHasErrors(['game' => $message]);
    }

    public function test_order_costs_resources_and_finishes_on_time(): void
    {
        $this->build('woodcutter', 2)->assertRedirect("/spiel/dorf/{$this->village->id}/gebaeude/headquarters")->assertSessionHasNoErrors();

        $order = BuildOrder::sole();
        $this->assertSame([100, 50, 10], [$order->wood, $order->clay, $order->iron]);
        $this->assertSame([900_000, 950_000, 990_000], array_values($this->village->fresh()->only(['wood', 'clay', 'iron'])));
        $this->assertSame('12:20:00.000', $order->finishes_at->format('H:i:s.v')); // 1000 s x 1,2

        Carbon::setTestNow('2026-05-01 12:19:59.999');
        app(EventProcessor::class)->processDue(now());
        $this->assertSame(1, $this->village->fresh()->level(Building::Woodcutter));

        Carbon::setTestNow('2026-05-01 12:20:00.000');
        app(EventProcessor::class)->processDue(now());
        $this->assertSame(2, $this->village->fresh()->level(Building::Woodcutter));
        $this->assertSame(OrderStatus::Done, $order->fresh()->status);
    }

    public function test_late_processing_gives_the_same_result_as_punctual_processing(): void
    {
        $this->build('woodcutter', 2);

        // Der Worker war aus. Erst drei Stunden später ruft jemand die Seite auf.
        Carbon::setTestNow('2026-05-01 15:20:00');
        $this->get('/spiel')->assertOk()->assertSee('data-milli="1051333"', false); // 900 + 13,333 + 3 x 46

        $this->assertSame('12:20:00', $this->village->fresh()->resources_at->format('H:i:s'));
    }

    public function test_second_order_waits_and_uses_new_headquarters_level(): void
    {
        $this->build('headquarters', 2);
        $this->build('woodcutter', 2);

        [$first, $second] = BuildOrder::oldest('id')->get();
        $this->assertTrue($second->starts_at->equalTo($first->finishes_at));
        $this->assertSame(1_140_000, (int) $second->starts_at->diffInMilliseconds($second->finishes_at)); // 1200 s x 0,95
    }

    public function test_same_building_can_be_queued_twice(): void
    {
        $this->build('woodcutter', 2);
        $this->build('woodcutter', 3);

        $this->assertSame([2, 3], BuildOrder::oldest('id')->pluck('target_level')->all());

        Carbon::setTestNow('2026-05-02 12:00:00');
        app(EventProcessor::class)->processDue(now());
        $this->assertSame(3, $this->village->fresh()->level(Building::Woodcutter));
    }

    public function test_double_click_orders_only_once(): void
    {
        $this->build('woodcutter', 2);
        $this->assertRefused($this->build('woodcutter', 2), 'Der Ausbau hat sich inzwischen geändert. Bitte prüfe die Bauschleife.');

        $this->assertDatabaseCount('build_orders', 1);
        $this->assertSame(900_000, $this->village->fresh()->wood);
    }

    public function test_queue_is_limited(): void
    {
        $this->build('woodcutter', 2);
        $this->build('clay_pit', 2);

        $this->assertRefused($this->build('iron_mine', 2), 'Die Bauschleife ist voll.');
    }

    public function test_missing_resources_are_refused_to_the_last_unit(): void
    {
        $this->village->forceFill(['wood' => 99_999])->save();
        $this->assertRefused($this->build('woodcutter', 2), 'Dafür hast du nicht genug Rohstoffe.');
        $this->assertDatabaseCount('build_orders', 0);
        $this->assertDatabaseCount('game_events', 0);

        $this->village->forceFill(['wood' => 100_000])->save();
        $this->build('woodcutter', 2)->assertSessionHasNoErrors();
        $this->assertSame(0, $this->village->fresh()->wood);
    }

    public function test_requirements_storage_and_maximum_are_enforced(): void
    {
        $this->assertRefused($this->build('barracks', 1), 'Benötigt Hauptgebäude 3.');

        $this->village = $this->village(['headquarters' => 20, 'market' => 10, 'workshop' => 5]);
        $this->assertRefused($this->build('residence', 1), 'Dein Lager ist zu klein.');

        $this->village = $this->village(['woodcutter' => 30]);
        $this->assertRefused($this->build('woodcutter', 31), 'Höchste Stufe erreicht.');
    }

    public function test_invalid_input_and_foreign_villages_are_rejected(): void
    {
        $this->build('palast', 1)->assertSessionHasErrors('building');
        $this->post("/spiel/dorf/{$this->village->id}/bauen", ['building' => ['x'], 'level' => 'x'])->assertSessionHasErrors(['building', 'level']);

        $this->build('woodcutter', 2);
        $this->actingAs(User::factory()->create());
        $this->build('clay_pit', 2)->assertNotFound();
        $this->cancel(BuildOrder::sole())->assertNotFound();
        $this->assertSame(OrderStatus::Active, BuildOrder::sole()->status);
    }

    public function test_cancelling_refunds_eighty_percent(): void
    {
        $this->build('woodcutter', 2);
        $order = BuildOrder::sole();

        $this->cancel($order)->assertSessionHasNoErrors();
        $this->assertSame([980_000, 990_000, 998_000], array_values($this->village->fresh()->only(['wood', 'clay', 'iron'])));
        $this->assertSame(EventStatus::Cancelled, GameEvent::sole()->status);

        // Kein zweites Mal
        $this->cancel($order)->assertSessionHasErrors('game');
        $this->assertSame(980_000, $this->village->fresh()->wood);

        Carbon::setTestNow('2026-05-02 12:00:00');
        app(EventProcessor::class)->processDue(now());
        $this->assertSame(1, $this->village->fresh()->level(Building::Woodcutter));
    }

    public function test_refund_never_exceeds_storage(): void
    {
        $this->build('woodcutter', 2);
        $this->village->forceFill(['wood' => 1_190_000])->save();

        $this->cancel(BuildOrder::sole());

        $this->assertSame(1_200_000, $this->village->fresh()->wood);
    }

    public function test_only_the_last_order_can_be_cancelled(): void
    {
        $this->build('woodcutter', 2);
        $this->build('woodcutter', 3);
        [$first, $second] = BuildOrder::oldest('id')->get();

        $this->cancel($first)->assertSessionHasErrors('game');
        $this->cancel($second)->assertSessionHasNoErrors();
        $this->cancel($first)->assertSessionHasNoErrors();
    }

    public function test_finished_order_cannot_be_cancelled_anymore(): void
    {
        $this->build('woodcutter', 2);
        Carbon::setTestNow('2026-05-01 12:20:00');

        $this->cancel(BuildOrder::sole())->assertSessionHasErrors('game');

        $this->assertSame(2, $this->village->fresh()->level(Building::Woodcutter));
    }

    public function test_headquarters_15_unlocks_a_third_slot(): void
    {
        foreach ([14 => 2, 15 => 3, 30 => 3] as $level => $slots) {
            $village = Village::factory()->withBuildings(['headquarters' => $level, 'storage' => 10])->create(['wood' => 5_000_000, 'clay' => 5_000_000, 'iron' => 5_000_000]);
            $this->actingAs($village->user);

            for ($i = 1; $i <= $slots; $i++) {
                $this->post("/spiel/dorf/{$village->id}/bauen", ['building' => 'farm', 'level' => $i + 1])->assertSessionHasNoErrors();
            }
            $this->assertRefused($this->from('/spiel')->post("/spiel/dorf/{$village->id}/bauen", ['building' => 'farm', 'level' => $slots + 2]), 'Die Bauschleife ist voll.');
            $this->assertCount($slots, $village->buildQueue());
            $this->get("/spiel/dorf/{$village->id}/gebaeude/headquarters")->assertSee("Bauschleife ({$slots} von {$slots})");
        }
    }

    private function finish(BuildOrder $order): TestResponse
    {
        return $this->from('/spiel')->post("/spiel/dorf/{$this->village->id}/bauauftrag/{$order->id}/fertigstellen");
    }

    public function test_an_almost_finished_order_can_be_completed_at_once(): void
    {
        $this->build('headquarters', 2);
        $this->build('woodcutter', 2);
        [$first, $second] = BuildOrder::oldest('id')->get();
        $length = $second->starts_at->diffInMilliseconds($second->finishes_at);

        Carbon::setTestNow('2026-05-01 12:14:59.999'); // noch 5 Minuten und eine Tausendstel
        $this->get('/spiel')->assertSee('data-enable-after="1"', false);
        $this->assertRefused($this->finish($first), 'Sofort fertigstellen geht erst kurz vor Schluss.');

        Carbon::setTestNow('2026-05-01 12:15:00.000');
        $stock = $this->village->fresh()->stockAt(Resource::Wood, now());
        $this->finish($first)->assertRedirect('/spiel')->assertSessionHasNoErrors();
        $this->assertSame(2, $this->village->fresh()->level(Building::Headquarters));
        $this->assertSame($stock, $this->village->fresh()->stockAt(Resource::Wood, now()));

        // Der nächste rückt nach und dauert so lange wie vorher.
        $second->refresh();
        $this->assertEquals(now(), $second->starts_at);
        $this->assertSame($length, $second->starts_at->diffInMilliseconds($second->finishes_at));
        $this->assertRefused($this->finish($first), 'Dieser Auftrag läuft nicht mehr.');
        $this->assertRefused($this->finish($second), 'Sofort fertigstellen geht erst kurz vor Schluss.');
        Carbon::setTestNow($second->finishes_at);
        app(EventProcessor::class)->processDue(now());
        $this->assertSame(2, $this->village->fresh()->level(Building::Woodcutter));
    }

    public function test_finishing_a_waiting_order_finishes_those_before_it(): void
    {
        config(['game.buildings.woodcutter.seconds' => 100, 'game.buildings.headquarters.seconds' => 100]);
        $this->build('headquarters', 2);
        $this->build('woodcutter', 2);
        $this->finish(BuildOrder::latest('id')->first())->assertSessionHasNoErrors();
        $this->assertSame([2, 2], [$this->village->fresh()->level(Building::Headquarters), $this->village->fresh()->level(Building::Woodcutter)]);
        $this->assertDatabaseMissing('game_events', ['status' => 'pending']);
    }

    public function test_nobody_finishes_orders_of_others_and_it_can_be_switched_off(): void
    {
        config(['game.buildings.woodcutter.seconds' => 100]);
        $this->build('woodcutter', 2);
        $order = BuildOrder::sole();
        config(['game.construction.instant_finish_seconds' => 0]);
        $this->get('/spiel')->assertDontSee('Sofort fertig');
        $this->assertRefused($this->finish($order), 'Sofort fertigstellen geht erst kurz vor Schluss.');
        config(['game.construction.instant_finish_seconds' => 300]);
        $this->actingAs(User::factory()->create());
        $this->finish($order)->assertNotFound();
        $this->assertSame(OrderStatus::Active, $order->fresh()->status);
    }

    public function test_the_village_follows_the_real_sun(): void
    {
        // Deutschland am 1. Mai: Aufgang kurz vor 6 Uhr, Untergang gegen 20:45 Uhr
        foreach (['2026-05-01 12:00' => false, '2026-05-01 18:30' => false, '2026-05-01 19:00' => true, '2026-05-01 23:59' => true, '2026-05-02 02:00' => true, '2026-05-02 04:30' => false,
            '2026-12-21 15:30' => true, '2026-06-21 19:00' => false] as $time => $night) {
            Carbon::setTestNow($time);
            $sun = Daylight::at(now());
            $this->assertSame($night, $sun->isNight, $time);
            $this->assertTrue($sun->changesAt->isFuture() && $sun->changesAt->diffInHours(now(), true) < 17);
            $page = $this->get('/spiel')->assertOk()->assertSee($night ? 'Uhr auf.' : 'Uhr unter.');
            $night ? $page->assertSee('class="scene night"', false) : $page->assertDontSee('scene night', false);
        }

        // Polarnacht und Mitternachtssonne
        config(['game.world.sun' => ['latitude' => 80, 'longitude' => 10]]);
        $this->assertTrue(Daylight::at(Carbon::parse('2026-12-21'))->isNight);
        $this->assertFalse(Daylight::at(Carbon::parse('2026-06-21'))->isNight);
    }
}
