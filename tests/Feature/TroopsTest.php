<?php

namespace Tests\Feature;

use App\Enums\Building;
use App\Enums\MovementType;
use App\Enums\OrderStatus;
use App\Enums\Resource;
use App\Enums\Unit;
use App\Game\Events\EventProcessor;
use App\Game\Garrison;
use App\Game\Movements;
use App\Models\BuildOrder;
use App\Models\Movement;
use App\Models\RecruitmentOrder;
use App\Models\User;
use App\Models\Village;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TroopsTest extends TestCase
{
    use RefreshDatabase;

    private Village $home;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-05-01 12:00:00.000');
        // Hier geht es um Truppen, die Bevölkerung der Gebäude prüft PopulationTest.
        foreach (Building::cases() as $building) {
            config(["game.buildings.{$building->value}.population" => 0]);
        }
        $this->home = $this->village(100, 100, ['barracks' => 3, 'storage' => 10, 'farm' => 1]);
        $this->actingAs($this->home->user);
    }

    /** @param array<string, int> $levels */
    private function village(int $x, int $y, array $levels = [], ?User $user = null): Village
    {
        return Village::factory()->withBuildings($levels)->create([
            'x' => $x, 'y' => $y, 'wood' => 5_000_000, 'clay' => 5_000_000, 'iron' => 5_000_000,
            ...($user ? ['user_id' => $user->id] : []),
        ]);
    }

    private function recruit(string $unit, mixed $amount): TestResponse
    {
        return $this->from('/spiel/truppen')->post("/spiel/dorf/{$this->home->id}/rekrutieren", ['unit' => $unit, 'amount' => $amount]);
    }

    /** @param array<string, mixed> $units */
    private function send(Village $target, string $type, array $units): TestResponse
    {
        return $this->from('/spiel/karte')->post("/spiel/dorf/{$this->home->id}/senden/{$target->id}", ['type' => $type, 'units' => $units]);
    }

    /** @param array<string, int> $units */
    private function garrison(array $units): void
    {
        app(Garrison::class)->add($this->home->id, $this->home->id, $units);
    }

    /** @return array<string, int> */
    private function at(Village $location, ?Village $home = null): array
    {
        return app(Garrison::class)->at($location->id, ($home ?? $this->home)->id);
    }

    private function advanceTo(string $time): void
    {
        Carbon::setTestNow($time);
        app(EventProcessor::class)->processDue(now());
    }

    private function assertRefused(TestResponse $response, string $message): void
    {
        $response->assertRedirect()->assertSessionHasErrors(['game' => $message]);
    }

    // --- Entlassen ---

    public function test_disbanding_removes_own_troops_at_home_only(): void
    {
        $friend = $this->village(100, 101);
        $this->garrison(['spearman' => 100, 'axeman' => 5]);
        app(Garrison::class)->add($this->home->id, $friend->id, ['spearman' => 50]);
        $url = "/spiel/dorf/{$this->home->id}/entlassen";
        $wood = $this->home->wood;

        $this->get('/spiel/truppen')->assertOk()->assertSee('Truppen entlassen')->assertSee('unit-art');
        $this->from('/spiel/truppen')->post($url, ['units' => ['spearman' => 1]])->assertSessionHasErrors('confirm');
        foreach ([['spearman' => 101], ['axeman' => 1, 'rider' => 1], ['spearman' => 0], ['spearman' => '']] as $units) {
            $this->post($url, ['units' => $units, 'confirm' => 1])->assertSessionHasErrors('game');
        }
        foreach ([['spearman' => -1], ['drache' => 1], 'x'] as $units) {
            $this->post($url, ['units' => $units, 'confirm' => 1])->assertSessionHasErrors();
        }
        $this->assertSame(['axeman' => 5, 'spearman' => 100], collect($this->at($this->home))->sortKeys()->all());

        $this->post($url, ['units' => ['spearman' => 60, 'axeman' => 5], 'confirm' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(['spearman' => 40], $this->at($this->home));
        $this->assertSame(['spearman' => 50], $this->at($this->home, $friend));
        $this->assertSame($wood, $this->home->fresh()->wood);
        $this->get('/spiel/truppen')->assertSee('40 / 240');

        $this->actingAs($friend->user)->post($url, ['units' => ['spearman' => 1], 'confirm' => 1])->assertNotFound();
    }

    // --- Rekrutierung ---

    public function test_units_become_ready_one_by_one(): void
    {
        $this->recruit('shieldbearer', 3)->assertSessionHasNoErrors(); // je 10 Minuten
        $this->assertSame(5_000_000 - 120_000, $this->home->fresh()->wood);

        // Anzeige zeigt fertige Einheiten, bevor sie verbucht sind.
        Carbon::setTestNow('2026-05-01 12:20:00');
        $this->get('/spiel/truppen')->assertOk()->assertSee('2 von 3 fertig');

        // Zwei fertige lassen sich schon losschicken, die dritte nicht.
        $friend = $this->village(100, 101);
        $this->assertRefused($this->send($friend, 'support', ['shieldbearer' => 3]), 'So viele Truppen stehen hier nicht bereit.');
        $this->send($friend, 'support', ['shieldbearer' => 2])->assertSessionHasNoErrors();
        $this->assertSame([], $this->at($this->home));

        $this->advanceTo('2026-05-01 12:30:00');
        $this->assertSame(['shieldbearer' => 1], $this->at($this->home));
        $this->assertSame(OrderStatus::Done, RecruitmentOrder::sole()->status);
    }

    public function test_orders_in_one_building_run_one_after_another(): void
    {
        $this->home = $this->village(1, 1, ['barracks' => 1, 'stable' => 1, 'storage' => 10], $this->home->user);
        $this->recruit('spearman', 10); // 60 Minuten
        $this->recruit('spearman', 1);
        $this->recruit('scout', 1);     // Stall arbeitet parallel

        $starts = RecruitmentOrder::oldest('id')->get()->map(fn ($o) => $o->starts_at->format('H:i'))->all();
        $this->assertSame(['12:00', '13:00', '12:00'], $starts);
    }

    public function test_recruiting_rules(): void
    {
        $this->assertRefused($this->recruit('scout', 1), 'Benötigt Stall 1.');
        $this->assertRefused($this->recruit('spearman', 240), 'Dafür hast du nicht genug Rohstoffe.');
        $this->assertRefused($this->recruit('spearman', 241), 'Dein Bauernhof kann so viele Truppen nicht ernähren.');
        foreach ([0, -5, 1.5, 'x', '', 10_001] as $amount) {
            $this->recruit('spearman', $amount)->assertSessionHasErrors('amount');
        }
        $this->recruit('drache', 1)->assertSessionHasErrors('unit');
        $this->assertDatabaseCount('recruitment_orders', 0);
        $this->assertSame(5_000_000, $this->home->fresh()->wood);
    }

    public function test_population_counts_troops_wherever_they_are(): void
    {
        $friend = $this->village(100, 101);
        $this->garrison(['spearman' => 100]);
        app(Garrison::class)->add($friend->id, $this->home->id, ['spearman' => 60]);
        $this->send($friend, 'support', ['spearman' => 50]);
        $this->recruit('spearman', 20);

        // 50 daheim + 60 auswärts + 50 unterwegs + 20 in Ausbildung = 180 von 240
        $this->get('/spiel/truppen')->assertSee('180 / 240');
        $this->assertRefused($this->recruit('spearman', 61), 'Dein Bauernhof kann so viele Truppen nicht ernähren.');
        $this->recruit('spearman', 60)->assertSessionHasNoErrors();
    }

    public function test_residence_limits_governors(): void
    {
        $this->home = $this->village(1, 1, ['residence' => 1, 'storage' => 30, 'farm' => 20], $this->home->user);
        $this->home->forceFill(['wood' => 90_000_000, 'clay' => 90_000_000, 'iron' => 90_000_000])->save();

        $this->recruit('governor', 1)->assertSessionHasNoErrors();
        $this->assertRefused($this->recruit('governor', 1), 'Dafür reichen Residenz oder Bauernhof nicht aus.');
    }

    public function test_each_building_takes_two_orders(): void
    {
        $this->home = $this->village(1, 1, ['barracks' => 3, 'stable' => 3, 'workshop' => 1, 'storage' => 10, 'farm' => 10], $this->home->user);

        $this->recruit('spearman', 2)->assertSessionHasNoErrors(); // bis 12:12
        $this->recruit('axeman', 2)->assertSessionHasNoErrors();   // wartet dahinter
        foreach (['spearman', 'axeman', 'shieldbearer'] as $unit) {
            $this->assertRefused($this->recruit($unit, 1), 'Kaserne: Hier laufen schon 2 Aufträge, mehr geht gerade nicht.');
        }
        $this->recruit('rider', 1)->assertSessionHasNoErrors();
        $this->recruit('scout', 1)->assertSessionHasNoErrors();
        $this->assertRefused($this->recruit('scout', 1), 'Stall: Hier laufen schon 2 Aufträge, mehr geht gerade nicht.');
        $this->recruit('ram', 1)->assertSessionHasNoErrors();

        // Die Dorfansicht zeigt je Gebäude eine Zeit für alle Aufträge zusammen.
        $page = $this->get("/spiel/dorf/{$this->home->id}")->assertOk()->assertSee('wartet, fertig in');
        $this->assertSame(3, substr_count($page->getContent(), 'class="plot-drill"'));

        // Danach ist die Kaserne wieder frei.
        $this->advanceTo('2026-05-01 13:00:00');
        $this->recruit('axeman', 1)->assertSessionHasNoErrors();
    }

    public function test_building_trains_its_own_units_and_the_village_shows_it(): void
    {
        $url = "/spiel/dorf/{$this->home->id}/gebaeude/barracks";
        $this->get($url)->assertOk()->assertSee('Truppen ausbilden')->assertSee('data-each="45"', false)->assertSee('Axtkämpfer')->assertDontSee('Kavallerie');
        $this->get('/spiel')->assertDontSee('class="drill', false);

        $this->from($url)->post("/spiel/dorf/{$this->home->id}/rekrutieren", ['unit' => 'spearman', 'amount' => 2])->assertRedirect($url);
        $this->get($url)->assertSee('0 von 2 fertig')->assertSee('Ausbilden</button>', false);
        $this->get('/spiel')->assertSee('class="drill', false)->assertSee('Kaserne, Stufe 3, bildet Speerträger aus');
    }

    public function test_village_shows_the_time_of_every_construction_and_training(): void
    {
        $this->home = $this->village(1, 1, ['headquarters' => 15, 'barracks' => 3, 'stable' => 3, 'workshop' => 1, 'storage' => 20, 'farm' => 20], $this->home->user);
        $this->home->forceFill(['wood' => 50_000_000, 'clay' => 50_000_000, 'iron' => 50_000_000])->save();
        $times = fn (string $class): int => substr_count($this->get("/spiel/dorf/{$this->home->id}")->assertOk()->getContent(), "class=\"{$class}\"");
        $build = fn (string $building, int $level) => $this->post("/spiel/dorf/{$this->home->id}/bauen", ['building' => $building, 'level' => $level])->assertSessionHasNoErrors();
        $this->assertSame([0, 0], [$times('plot-work'), $times('plot-drill')]);

        // Dreimal dasselbe Gebäude: eine Zeit, bis alle drei fertig sind
        foreach ([2, 3, 4] as $level) {
            $build('woodcutter', $level);
        }
        $this->assertSame(1, $times('plot-work'));
        $total = BuildOrder::max('finishes_at');
        $left = CarbonImmutable::parse($total)->getTimestampMs() - now()->getTimestampMs();
        $this->get("/spiel/dorf/{$this->home->id}")->assertSee("class=\"plot-time\" x=\"0\" y=\"-11\" data-countdown=\"{$left}\"", false);

        BuildOrder::query()->delete();
        foreach (['clay_pit', 'iron_mine', 'barracks'] as $building) {
            $build($building, $this->home->level(Building::from($building)) + 1);
        }
        foreach (['axeman', 'rider', 'ram'] as $unit) {
            $this->recruit($unit, 2)->assertSessionHasNoErrors();
        }
        $this->assertSame([3, 3], [$times('plot-work'), $times('plot-drill')]);
        $this->get("/spiel/dorf/{$this->home->id}")->assertSee('Axtkämpfer: 0 von 2 fertig')->assertSee('Rammbock: 0 von 2 fertig');
    }

    public function test_cancelled_training_keeps_ready_units_and_refunds_the_rest(): void
    {
        $this->home->forceFill(['wood' => 1_000_000, 'clay' => 1_000_000, 'iron' => 1_000_000])->save();
        $this->recruit('shieldbearer', 10)->assertSessionHasNoErrors(); // je 10 Minuten, je 40 Holz
        $order = RecruitmentOrder::sole();
        $url = "/spiel/dorf/{$this->home->id}/ausbildung/{$order->id}/abbrechen";

        $stranger = $this->village(5, 5);
        $this->actingAs($stranger->user)->post($url)->assertNotFound();
        $this->assertRefused($this->from('/spiel')->post("/spiel/dorf/{$stranger->id}/ausbildung/{$order->id}/abbrechen"), 'Diese Ausbildung läuft nicht mehr.');

        Carbon::setTestNow('2026-05-01 12:35:00');
        $this->actingAs($this->home->user);
        $before = $this->home->fresh()->stockAt(Resource::Wood, now());
        $this->post($url)->assertSessionHasNoErrors();

        $this->assertSame(['shieldbearer' => 3], $this->at($this->home));
        $this->assertSame($before + 224_000, $this->home->fresh()->wood); // 7 x 40 x 80 %
        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);

        // Kein zweites Mal, und später kommt nichts nach.
        $this->assertRefused($this->post($url), 'Diese Ausbildung läuft nicht mehr.');
        $this->advanceTo('2026-05-01 14:00:00');
        $this->assertSame(['shieldbearer' => 3], $this->at($this->home));
        $this->get('/spiel/truppen')->assertSee('3 / 240');
    }

    public function test_waiting_orders_move_up_after_a_cancellation(): void
    {
        $this->recruit('shieldbearer', 6); // bis 13:00
        $this->recruit('shieldbearer', 3); // bis 13:30
        [$first, $second] = RecruitmentOrder::oldest('id')->get();

        Carbon::setTestNow('2026-05-01 12:15:00');
        $this->post("/spiel/dorf/{$this->home->id}/ausbildung/{$first->id}/abbrechen")->assertSessionHasNoErrors();

        $this->assertSame('12:15', $second->fresh()->starts_at->format('H:i'));
        $this->advanceTo('2026-05-01 12:45:00');
        $this->assertSame(['shieldbearer' => 4], $this->at($this->home));
        $this->assertSame(OrderStatus::Done, $second->fresh()->status);
    }

    // --- Bewegungen ---

    public function test_support_travels_stays_and_returns(): void
    {
        $friend = $this->village(103, 104); // 5 Felder
        $this->garrison(['spearman' => 30, 'shieldbearer' => 5]);

        $this->send($friend, 'support', ['spearman' => 10, 'shieldbearer' => 5])->assertSessionHasNoErrors();
        $this->assertSame(['spearman' => 20], $this->at($this->home));
        $this->assertSame('13:50:00', Movement::sole()->arrives_at->format('H:i:s')); // 5 x 22 Minuten

        $this->advanceTo('2026-05-01 13:49:59.999');
        $this->assertSame([], $this->at($friend));
        $this->advanceTo('2026-05-01 13:50:00');
        $this->assertEquals(['spearman' => 10, 'shieldbearer' => 5], $this->at($friend));

        $this->post("/spiel/dorf/{$this->home->id}/heimschicken/{$friend->id}/{$this->home->id}")->assertSessionHasNoErrors();
        $this->assertSame([], $this->at($friend));
        $this->advanceTo('2026-05-01 15:40:00');
        $this->assertEquals(['spearman' => 30, 'shieldbearer' => 5], $this->at($this->home));
    }

    public function test_host_can_send_support_home_but_strangers_cannot(): void
    {
        $friend = $this->village(100, 101);
        app(Garrison::class)->add($friend->id, $this->home->id, ['spearman' => 7]);
        $stranger = $this->village(50, 50);

        $this->actingAs($stranger->user);
        $this->post("/spiel/dorf/{$stranger->id}/heimschicken/{$friend->id}/{$this->home->id}")->assertNotFound();
        $this->post("/spiel/dorf/{$friend->id}/heimschicken/{$friend->id}/{$this->home->id}")->assertNotFound();
        $this->assertSame(['spearman' => 7], $this->at($friend));

        $this->actingAs($friend->user);
        $this->post("/spiel/dorf/{$friend->id}/heimschicken/{$friend->id}/{$this->home->id}")->assertSessionHasNoErrors();
        $this->assertSame([], $this->at($friend));

        // Ein zweites Mal ist nichts mehr da, und eigene Truppen lassen sich so nicht verschieben.
        $this->post("/spiel/dorf/{$friend->id}/heimschicken/{$friend->id}/{$this->home->id}")->assertSessionHasErrors('game');
        app(Garrison::class)->add($friend->id, $friend->id, ['spearman' => 1]);
        $this->post("/spiel/dorf/{$friend->id}/heimschicken/{$friend->id}/{$friend->id}")->assertSessionHasErrors('game');
    }

    public function test_recall_takes_as_long_as_the_way_so_far(): void
    {
        $target = $this->village(100, 110);
        $this->garrison(['axeman' => 4]);
        $this->send($target, 'attack', ['axeman' => 4]);
        $movement = Movement::sole();

        Carbon::setTestNow('2026-05-01 12:07:00');
        $this->post("/spiel/dorf/{$this->home->id}/bewegung/{$movement->id}/zurueckrufen")->assertSessionHasNoErrors();
        $this->post("/spiel/dorf/{$this->home->id}/bewegung/{$movement->id}/zurueckrufen")->assertSessionHasErrors('game');

        $this->advanceTo('2026-05-01 12:14:00');
        $this->assertSame(['axeman' => 4], $this->at($this->home));
        $this->advanceTo('2026-05-02 12:00:00');
        $this->assertSame(['axeman' => 4], $this->at($this->home));
    }

    public function test_recall_is_only_possible_for_ten_minutes_and_own_troops(): void
    {
        $target = $this->village(100, 110);
        $this->garrison(['axeman' => 4]);
        $this->send($target, 'attack', ['axeman' => 4]);
        $movement = Movement::sole();

        $this->actingAs($target->user);
        $this->post("/spiel/dorf/{$target->id}/bewegung/{$movement->id}/zurueckrufen")->assertSessionHasErrors('game');

        $this->actingAs($this->home->user);
        Carbon::setTestNow('2026-05-01 12:10:00.001');
        $this->post("/spiel/dorf/{$this->home->id}/bewegung/{$movement->id}/zurueckrufen")->assertSessionHasErrors('game');
        $this->assertSame(OrderStatus::Active, $movement->fresh()->status);
    }

    public function test_return_delivers_loot_up_to_storage_capacity(): void
    {
        $capacity = 7280; // Lager 10
        $this->home->forceFill(['wood' => 7_000_000, 'clay' => 0])->save();
        $origin = $this->village(100, 101);
        app(Movements::class)->start(MovementType::Return, $this->home->id, $origin->id, $this->home->id, ['axeman' => 2], now()->toImmutable(), now()->addHour()->toImmutable(), ['wood' => 500, 'clay' => 500, 'iron' => 0]);

        $this->advanceTo('2026-05-01 13:00:00');

        $home = $this->home->fresh();
        $this->assertSame($capacity * 1000, $home->wood);
        $this->assertSame(540_000, $home->clay);
        $this->assertSame(['axeman' => 2], $this->at($this->home));
    }

    /** @return array<string, array{string, array<string, mixed>, string}> */
    public static function forbiddenOrders(): array
    {
        return [
            'niemand' => ['attack', ['axeman' => 0, 'rider' => null], 'Wähle mindestens eine Einheit aus.'],
            'zu viele' => ['attack', ['axeman' => 11], 'So viele Truppen stehen hier nicht bereit.'],
            'nicht vorhanden' => ['attack', ['rider' => 1], 'So viele Truppen stehen hier nicht bereit.'],
        ];
    }

    /** @param array<string, mixed> $units */
    #[DataProvider('forbiddenOrders')]
    public function test_forbidden_orders(string $type, array $units, string $message): void
    {
        $this->garrison(['axeman' => 10, 'scout' => 5]);

        $this->assertRefused($this->send($this->village(100, 101), $type, $units), $message);

        $this->assertDatabaseCount('movements', 0);
        $this->assertEquals(['axeman' => 10, 'scout' => 5], $this->at($this->home));
    }

    public function test_manipulated_input_is_rejected(): void
    {
        $this->garrison(['axeman' => 10]);
        $target = $this->village(100, 101);

        $this->send($target, 'return', ['axeman' => 1])->assertSessionHasErrors('type');
        $this->send($target, 'spy', ['axeman' => 1])->assertSessionHasErrors('type');
        $this->send($target, 'attack', ['axeman' => -1])->assertSessionHasErrors('units.axeman');
        $this->send($target, 'attack', ['drache' => 1])->assertSessionHasErrors('units');
        $this->post("/spiel/dorf/{$target->id}/senden/{$this->home->id}", ['type' => 'attack', 'units' => ['axeman' => 1]])->assertNotFound();
        $this->get("/spiel/dorf/{$target->id}/truppen")->assertNotFound();
        $this->assertDatabaseCount('movements', 0);
    }

    public function test_beginner_protection(): void
    {
        $this->garrison(['axeman' => 10, 'scout' => 5]);
        $this->protect($this->home->user, now()->addDay());
        $protected = $this->village(100, 101);
        $this->protect($protected->user, now()->addDay());

        foreach ([['axeman' => 1], ['scout' => 1]] as $units) {
            $this->assertRefused($this->send($protected, 'attack', $units), 'Dieser Spieler steht noch unter Anfängerschutz.');
        }
        $this->send($protected, 'support', ['axeman' => 1])->assertSessionHasNoErrors();

        // Verlassene Dörfer kosten den eigenen Schutz nicht, Spieler schon.
        $abandoned = Village::factory()->withBuildings()->create(['user_id' => null, 'x' => 99, 'y' => 99]);
        $this->send($abandoned, 'attack', ['axeman' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($this->home->user->fresh()->isProtected());

        $this->send($this->village(100, 102), 'attack', ['axeman' => 1])->assertSessionHasNoErrors();
        $this->assertFalse($this->home->user->fresh()->isProtected());
    }

    public function test_own_and_abandoned_villages_limit_order_types(): void
    {
        $this->garrison(['axeman' => 10]);
        $second = $this->village(100, 101, [], $this->home->user);
        $abandoned = Village::factory()->withBuildings()->create(['user_id' => null, 'x' => 99, 'y' => 99]);

        $this->assertRefused($this->send($second, 'attack', ['axeman' => 1]), 'Dieses Dorf gehört dir.');
        $this->assertRefused($this->send($abandoned, 'support', ['axeman' => 1]), 'Verlassene Dörfer kannst du nicht unterstützen.');
        $this->assertRefused($this->send($this->home, 'support', ['axeman' => 1]), 'Die Truppen stehen schon in diesem Dorf.');
        $this->send($second, 'support', ['axeman' => 1])->assertSessionHasNoErrors();
    }

    public function test_defender_sees_attack_without_strength_and_never_sees_scouts(): void
    {
        $this->garrison(['axeman' => 777, 'scout' => 5]);
        $this->home->forceFill(['name' => 'Räubernest'])->save();
        $target = $this->village(100, 110);

        // Nur Späher: Aus dem Angriff wird eine Spionage, von der niemand etwas merkt.
        $this->get("/spiel/dorf/{$this->home->id}/senden/{$target->id}")->assertSee('Angreifen')->assertDontSee('Ausspionieren');
        $this->send($target, 'attack', ['scout' => 5])->assertSessionHas('status', "Spionage unterwegs nach {$target->name}.");
        $this->assertSame(MovementType::Spy, Movement::sole()->type);
        $this->actingAs($target->user)->get('/spiel')->assertOk()->assertDontSee('Räubernest');

        $this->actingAs($this->home->user);
        $this->send($target, 'attack', ['axeman' => 777]);
        $this->actingAs($target->user)->get('/spiel')->assertOk()
            ->assertSee('Feindlicher Angriff')->assertSee('Räubernest')->assertDontSee('777');
    }

    public function test_sword_counts_incoming_attacks_and_leads_to_the_movements(): void
    {
        $this->garrison(['axeman' => 20, 'scout' => 5]);
        $target = $this->village(100, 110, ['headquarters' => 3, 'barracks' => 1, 'market' => 1, 'farm' => 5, 'storage' => 5]);
        $second = $this->village(100, 111, ['farm' => 5], $target->user);
        $pages = ["/spiel/dorf/{$target->id}", "/spiel/dorf/{$target->id}/gebaeude/barracks", "/spiel/dorf/{$target->id}/truppen", "/spiel/dorf/{$target->id}/markt", '/spiel/doerfer'];
        $sword = fn (int $count): string => '/alt="Eingehende Angriffe:"[^>]*>'.$count.'</';

        // Spionage verrät sich nicht.
        $this->send($target, 'attack', ['scout' => 5])->assertSessionHasNoErrors();
        $this->actingAs($target->user);
        foreach ($pages as $page) {
            $this->get($page)->assertOk()->assertDontSee('sword.svg');
        }

        $this->actingAs($this->home->user);
        $this->send($target, 'attack', ['axeman' => 5])->assertSessionHasNoErrors();
        $this->send($target, 'attack', ['axeman' => 5])->assertSessionHasNoErrors();
        $this->get("/spiel/dorf/{$this->home->id}")->assertOk()->assertDontSee('sword.svg');

        $this->travel(1)->minutes();
        $this->send($second, 'attack', ['axeman' => 5])->assertSessionHasNoErrors();

        // Überall steht die Summe aller Dörfer, der Klick führt zum nächsten Angriff.
        $this->actingAs($target->user);
        foreach ([...array_slice($pages, 0, 4), "/spiel/dorf/{$second->id}"] as $page) {
            $html = $this->get($page)->assertOk()->assertSee("/spiel/dorf/{$target->id}#truppenbewegungen", false)->getContent();
            $this->assertMatchesRegularExpression($sword(3), $html, $page);
            $this->assertSame(1, substr_count($html, 'sword.svg'), $page);
        }
        // Bei allen Dörfern zählt jedes für sich.
        $html = $this->get('/spiel/doerfer')->assertSee("/spiel/dorf/{$second->id}#truppenbewegungen", false)->getContent();
        $this->assertMatchesRegularExpression($sword(2), $html);
        $this->assertMatchesRegularExpression($sword(1), $html);
        $this->assertSame(2, substr_count($html, 'sword.svg'));

        // Die Bewegungen stehen im Dorf, nicht bei den Truppen.
        $this->get($pages[0])->assertSee('id="truppenbewegungen"', false);
        $this->get($pages[2])->assertDontSee('id="truppenbewegungen"', false)->assertDontSee('Feindlicher Angriff');
    }

    public function test_send_page_shows_travel_times(): void
    {
        $this->garrison(['axeman' => 10]);
        $target = $this->village(103, 104);

        $this->get("/spiel/dorf/{$this->home->id}/senden/{$target->id}")->assertOk()
            ->assertSee('1:30:00') // 5 x 18 Minuten
            ->assertSee('Angreifen');
        $this->get("/spiel/dorf/{$this->home->id}/senden/{$this->home->id}")->assertNotFound();
    }

    public function test_units_of_type_unit_are_all_shown(): void
    {
        $this->get('/spiel/truppen')->assertOk()->assertSee(array_map(fn (Unit $u) => $u->label(), Unit::cases()));
    }
}
