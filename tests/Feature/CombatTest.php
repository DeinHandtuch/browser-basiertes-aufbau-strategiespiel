<?php

namespace Tests\Feature;

use App\Enums\Building;
use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Enums\MovementType;
use App\Enums\OrderStatus;
use App\Enums\Unit;
use App\Game\Events\EventProcessor;
use App\Game\Garrison;
use App\Game\Movements;
use App\Game\VillageLock;
use App\Models\GameEvent;
use App\Models\Movement;
use App\Models\RecruitmentOrder;
use App\Models\Report;
use App\Models\ReportRecipient;
use App\Models\User;
use App\Models\Village;
use App\Models\World;
use App\Models\WorldPlayer;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CombatTest extends TestCase
{
    use RefreshDatabase;

    private Village $attacker;

    private Village $defender;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-05-01 12:00:00.000');
        $this->attacker = $this->village('Angreiferdorf', 100, 100);
        $this->defender = $this->village('Zieldorf', 100, 101);
    }

    /** @param array<string, int> $levels */
    private function village(string $name, int $x, int $y, array $levels = [], ?User $user = null): Village
    {
        return Village::factory()->withBuildings($levels)->create([
            'name' => $name, 'x' => $x, 'y' => $y, ...($user ? ['user_id' => $user->id] : []),
        ]);
    }

    /** @param array<string, int> $units */
    private function station(Village $location, array $units, ?Village $home = null): void
    {
        app(Garrison::class)->add($location->id, ($home ?? $location)->id, $units);
    }

    /** @return array<string, int> */
    private function at(Village $location, ?Village $home = null): array
    {
        return app(Garrison::class)->at($location->id, ($home ?? $location)->id);
    }

    /** @param array<string, int> $units */
    private function launch(MovementType $type, array $units, string $arrival = '13:00:00', ?Village $from = null, ?Village $to = null): Movement
    {
        $from ??= $this->attacker;
        $to ??= $this->defender;

        return app(Movements::class)->start($type, $from->id, $from->id, $to->id, $units, CarbonImmutable::now(), CarbonImmutable::parse("2026-05-01 {$arrival}"));
    }

    private function advanceTo(string $time): void
    {
        Carbon::setTestNow("2026-05-01 {$time}");
        app(EventProcessor::class)->processDue(now());
        $this->assertSame(0, GameEvent::where('attempts', '>', 0)->count(), 'Ein Ereignis ist gescheitert: '.GameEvent::max('error'));
    }

    private function reportFor(Village|User $who): ReportRecipient
    {
        return ReportRecipient::with('report')->where('user_id', $who instanceof User ? $who->id : $who->user_id)->latest('id')->firstOrFail();
    }

    // --- Angriff ---

    public function test_victory_brings_loot_home(): void
    {
        $this->defender->forceFill(['wood' => 300_000, 'clay' => 200_000, 'iron' => 100_000])->save();
        $this->station($this->defender, ['spearman' => 50]);
        $this->launch(MovementType::Attack, ['axeman' => 100]);

        $this->advanceTo('13:00:00');

        // 85 überleben und tragen 850. Im Dorf liegen je 40 mehr aus einer Stunde Produktion.
        $defender = $this->defender->fresh();
        $this->assertSame([0, 0, 0], [$defender->wood, $defender->clay, $defender->iron]);
        $this->assertSame([], $this->at($this->defender));

        $return = Movement::where('type', MovementType::Return)->sole();
        $this->assertSame([340, 240, 140], [$return->wood, $return->clay, $return->iron]);
        $this->assertSame('13:18:00', $return->arrives_at->format('H:i:s')); // 1 Feld x 18 Minuten

        $this->advanceTo('13:18:00');
        $this->assertSame(['axeman' => 85], $this->at($this->attacker));
        $this->assertSame(340_000 + 52_000, $this->attacker->fresh()->wood); // Beute + 78 Minuten Produktion
    }

    public function test_defeat_returns_nobody_and_hides_the_defense(): void
    {
        $this->station($this->defender, ['shieldbearer' => 777]);
        $this->launch(MovementType::Attack, ['axeman' => 10]);

        $this->advanceTo('13:00:00');

        $this->assertSame(0, Movement::where('type', MovementType::Return)->count());
        $report = $this->reportFor($this->attacker);
        $this->actingAs($this->attacker->user)->get("/spiel/berichte/{$report->id}")->assertOk()
            ->assertSee('Niemand ist zurückgekehrt')->assertDontSee('777')->assertDontSee('Schildkämpfer');
        $this->actingAs($this->defender->user)->get('/spiel/berichte/'.$this->reportFor($this->defender)->id)->assertOk()
            ->assertSee('abgewehrt')->assertSee('777');
    }

    public function test_hideout_protects_resources(): void
    {
        $this->defender = $this->village('Versteckt', 100, 102, ['hideout' => 1]);
        $this->defender->forceFill(['wood' => 200_000])->save();
        $this->launch(MovementType::Attack, ['rider' => 100]);

        $this->advanceTo('13:00:00');

        $this->assertSame(150_000, $this->defender->fresh()->wood);
        $this->assertSame(90, Movement::where('type', MovementType::Return)->sole()->wood);
    }

    public function test_rams_damage_the_wall_permanently_even_in_defeat(): void
    {
        $this->defender = $this->village('Festung', 100, 102, ['wall' => 10]);
        $points = $this->defender->points;
        $this->station($this->defender, ['shieldbearer' => 1000]);
        $this->launch(MovementType::Attack, ['ram' => 50]);

        $this->advanceTo('13:00:00');

        $defender = $this->defender->fresh();
        $this->assertSame(5, $defender->level(Building::Wall));
        $this->assertNotSame($points, $defender->points);
    }

    public function test_wall_order_in_progress_does_not_restore_damage(): void
    {
        $this->defender = $this->village('Festung', 100, 102, ['wall' => 10]);
        $order = $this->defender->buildOrders()->forceCreate([
            'building' => Building::Wall, 'target_level' => 11, 'wood' => 0, 'clay' => 0, 'iron' => 0,
            'starts_at' => now(), 'finishes_at' => '2026-05-01 14:00:00', 'status' => OrderStatus::Active,
        ]);
        GameEvent::schedule(EventType::BuildFinished, $order->id, $order->finishes_at);
        $this->launch(MovementType::Attack, ['ram' => 50]);

        $this->advanceTo('14:00:00');

        $this->assertSame(6, $this->defender->fresh()->level(Building::Wall));
    }

    public function test_recruits_defend_from_the_moment_they_are_ready(): void
    {
        RecruitmentOrder::forceCreate([
            'village_id' => $this->defender->id, 'unit' => Unit::Spearman, 'amount' => 10, 'ms_per_unit' => 600_000,
            'starts_at' => now(), 'finishes_at' => now()->addMinutes(100), 'status' => OrderStatus::Active,
        ]);
        $this->launch(MovementType::Attack, ['axeman' => 100]);

        $this->advanceTo('13:00:00');

        $this->assertSame(['spearman' => 6], Report::sole()->data['defenders']);
    }

    public function test_supporters_fight_die_and_get_their_own_report(): void
    {
        $friend = $this->village('Freund', 50, 50);
        $this->station($this->defender, ['spearman' => 333]);
        $this->station($this->defender, ['shieldbearer' => 10], $friend);
        $this->launch(MovementType::Attack, ['axeman' => 1000]);

        $this->advanceTo('13:00:00');

        $this->assertSame([], $this->at($this->defender, $friend));
        $report = $this->reportFor($friend);
        $this->assertSame(['shieldbearer' => 10], $report->report->data['lost']);
        $this->actingAs($friend->user)->get("/spiel/berichte/{$report->id}")->assertOk()->assertSee('Schildkämpfer')->assertDontSee('333');
    }

    public function test_simultaneous_attacks_run_in_order_and_loot_only_once(): void
    {
        $second = $this->village('Zweiter', 100, 99);
        $this->defender->forceFill(['wood' => 60_000, 'clay' => 0, 'iron' => 0, 'resources_at' => '2026-05-01 13:00:00'])->save();
        $this->launch(MovementType::Attack, ['rider' => 10]);
        $this->launch(MovementType::Attack, ['rider' => 10], '13:00:00', $second);

        $this->advanceTo('13:00:00');

        $this->assertSame([60, 0], Movement::where('type', MovementType::Return)->orderBy('id')->pluck('wood')->all());
        $this->assertSame(0, $this->defender->fresh()->wood);
    }

    public function test_support_arriving_one_millisecond_earlier_helps(): void
    {
        $friend = $this->village('Freund', 50, 50);
        $this->launch(MovementType::Attack, ['axeman' => 10], '13:00:00.001');
        $this->launch(MovementType::Support, ['shieldbearer' => 100], '13:00:00.000', $friend);

        $this->advanceTo('13:00:01');

        $this->assertFalse(Report::whereJsonContains('data->won', false)->get()->isEmpty());
        $this->assertNotSame([], $this->at($this->defender, $friend));
    }

    public function test_villages_are_all_locked_before_anything_else_is_read(): void
    {
        DB::enableQueryLog();
        VillageLock::acquire([$this->defender->id, $this->attacker->id, $this->defender->id]);
        $queries = DB::getQueryLog();

        $this->assertStringContainsString('for update', $queries[0]['query']);
        $this->assertStringContainsString('for update', $queries[1]['query']);
        // Die Einstellungen der Welt gelten erst ab der Sperre.
        $this->assertStringContainsString('worlds', $queries[2]['query']);
        $this->assertStringContainsString('village_buildings', implode(' ', array_column(array_slice($queries, 3), 'query')));
    }

    // --- Spionage ---

    public function test_undetected_spies_report_everything(): void
    {
        $this->defender->forceFill(['wood' => 123_000])->save();
        $this->station($this->defender, ['spearman' => 42]);
        $this->station($this->attacker, ['axeman' => 9], $this->defender);
        $this->launch(MovementType::Spy, ['scout' => 5]);

        $this->advanceTo('13:00:00');

        $found = $this->reportFor($this->attacker)->report->data['found'];
        $this->assertSame(163, $found['resources']['wood']);
        $this->assertSame(['spearman' => 42], $found['troops']);
        $this->assertSame(['axeman' => 9], $found['troops_away']);
        $this->assertSame(1, $found['buildings']['headquarters']);
        // Der Bericht führt mit den gefundenen Truppen in den Simulator.
        $page = $this->actingAs($this->attacker->user)->get('/spiel/berichte/'.$this->reportFor($this->attacker)->id)->assertOk()->assertSee('Angriff simulieren');
        preg_match('#href="([^"]*/simulator\?[^"]*)"#', (string) $page->getContent(), $link);
        $this->get(html_entity_decode($link[1]))->assertOk()->assertSee('name="d[spearman]" type="number" inputmode="numeric" min="0" max="10000000" value="42"', false);
        $this->assertSame(0, ReportRecipient::where('user_id', $this->defender->user_id)->count());

        $this->advanceTo('13:09:00');
        $this->assertSame(['scout' => 5], $this->at($this->attacker));
    }

    public function test_enemy_scouts_reduce_what_spies_learn(): void
    {
        $this->station($this->defender, ['scout' => 50]);
        $this->launch(MovementType::Spy, ['scout' => 100]); // 35 % Verluste

        $this->advanceTo('13:00:00');

        $found = $this->reportFor($this->attacker)->report->data['found'];
        $this->assertArrayHasKey('buildings', $found);
        $this->assertArrayNotHasKey('troops_away', $found);
        // Der Verteidiger erfährt nur, wie viele er gefasst hat.
        $this->actingAs($this->defender->user)->get('/spiel/berichte/'.$this->reportFor($this->defender)->id)
            ->assertOk()->assertSee('35')->assertDontSee('100 ')->assertDontSee('Rohstoffe im Dorf');
        $this->assertSame(['scout' => 50], $this->at($this->defender));
    }

    public function test_failed_spies_learn_nothing(): void
    {
        $this->station($this->defender, ['scout' => 10]);
        $this->launch(MovementType::Spy, ['scout' => 10]);

        $this->advanceTo('13:00:00');

        $this->assertNull($this->reportFor($this->attacker)->report->data['found']);
        $this->actingAs($this->attacker->user)->get('/spiel/berichte/'.$this->reportFor($this->attacker)->id)->assertOk()->assertSee('gescheitert')->assertDontSee('Angriff simulieren');
    }

    public function test_scouts_in_an_attack_always_report(): void
    {
        $this->defender->forceFill(['wood' => 5_000_000])->save();
        $this->station($this->defender, ['spearman' => 50]);
        $this->station($this->attacker, ['rider' => 9], $this->defender);
        $this->launch(MovementType::Attack, ['axeman' => 100, 'scout' => 5]);

        $this->advanceTo('13:00:00');

        $report = $this->reportFor($this->attacker);
        $scouted = $report->report->data['scouted'];
        $this->assertSame(0, $report->report->data['lost']['scout']);
        $this->assertSame(intdiv($this->defender->fresh()->wood, 1000), $scouted['resources']['wood']); // nach der Plünderung
        $this->assertSame(['rider' => 9], $scouted['troops_away']);
        $this->assertSame(1, $scouted['buildings']['headquarters']);
        $this->actingAs($this->attacker->user)->get("/spiel/berichte/{$report->id}")->assertOk()
            ->assertSee('Von Spähern berichtet')->assertSee('Truppen außerhalb')->assertSee('Nächsten Angriff simulieren');
        $this->actingAs($this->defender->user)->get('/spiel/berichte/'.$this->reportFor($this->defender)->id)->assertOk()
            ->assertDontSee('Von Spähern berichtet')->assertDontSee('Nächsten Angriff');
    }

    public function test_scouts_return_even_from_a_lost_battle(): void
    {
        $this->station($this->defender, ['shieldbearer' => 777, 'scout' => 5]);
        $this->launch(MovementType::Attack, ['axeman' => 10, 'scout' => 10]);

        $this->advanceTo('13:00:00');

        $this->assertSame(['scout' => 6], Movement::where('type', MovementType::Return)->with('units')->sole()->amounts()); // 10 x (1 - 0,5^1,5)
        $report = $this->reportFor($this->attacker);
        $this->assertArrayHasKey('buildings', $report->report->data['scouted']);
        $this->assertArrayNotHasKey('troops_away', $report->report->data['scouted']);
        $this->actingAs($this->attacker->user)->get("/spiel/berichte/{$report->id}")->assertOk()->assertSee('verloren')->assertSee('777');
        $this->actingAs($this->attacker->user)->get('/spiel/berichte')->assertOk();
    }

    public function test_attack_with_caught_scouts_reports_nothing(): void
    {
        $this->station($this->defender, ['shieldbearer' => 777, 'scout' => 50]);
        $this->launch(MovementType::Attack, ['axeman' => 10, 'scout' => 10]);

        $this->advanceTo('13:00:00');

        $report = $this->reportFor($this->attacker);
        $this->assertNull($report->report->data['scouted']);
        $this->actingAs($this->attacker->user)->get("/spiel/berichte/{$report->id}")->assertOk()
            ->assertSee('Keiner deiner Späher')->assertDontSee('777')->assertDontSee('simulieren');
    }

    // --- Zustimmung und Eroberung ---

    public function test_governor_lowers_loyalty_only_in_victory(): void
    {
        $this->launch(MovementType::Attack, ['axeman' => 100, 'governor' => 1]);
        $this->advanceTo('13:00:00');

        $loyalty = $this->defender->fresh()->loyalty;
        $this->assertGreaterThanOrEqual(67, $loyalty);
        $this->assertLessThanOrEqual(75, $loyalty);
        $this->assertSame($this->defender->user_id, $this->defender->fresh()->user_id);
        $this->assertSame(1, Movement::where('type', MovementType::Return)->sole()->amounts()['governor']);

        // Eine Niederlage ändert nichts.
        $other = $this->village('Stark', 100, 98);
        $this->station($other, ['shieldbearer' => 5000]);
        $this->launch(MovementType::Attack, ['axeman' => 100, 'governor' => 1], '13:30:00', null, $other);
        $this->advanceTo('13:30:00');
        $this->assertSame(100, $other->fresh()->loyalty);
    }

    public function test_loyalty_recovers_by_the_hour_without_losing_fractions(): void
    {
        $this->defender->forceFill(['loyalty' => 50])->save();

        foreach (['12:40:00', '13:20:00', '14:00:00'] as $time) {
            $village = $this->defender->fresh();
            $village->settle(Carbon::parse("2026-05-01 {$time}"));
            $village->save();
        }
        $this->assertSame(52, $this->defender->fresh()->loyalty);

        $this->assertSame(100, $this->defender->fresh()->loyaltyAt(Carbon::parse('2026-06-01')));
    }

    public function test_conquest_transfers_the_village(): void
    {
        $friend = $this->village('Freund', 50, 50);
        $this->defender->forceFill(['loyalty' => 10, 'wood' => 100_000])->save();
        $this->station($this->defender, ['spearman' => 5]);
        $this->station($friend, ['spearman' => 7], $this->defender);
        $this->actingAs($this->defender->user)->post("/spiel/dorf/{$this->defender->id}/umbenennen", ['name' => 'Altheim'])->assertSessionHasNoErrors();
        $this->defender->forceFill(['clay' => 500_000, 'iron' => 500_000, 'wood' => 500_000])->save();
        $this->post("/spiel/dorf/{$this->defender->id}/bauen", ['building' => 'farm', 'level' => 2])->assertSessionHasNoErrors();
        $this->launch(MovementType::Attack, ['spearman' => 3], '14:00:00', $this->defender, $friend);
        $loser = $this->defender->user;
        WorldPlayer::insert(['world_id' => $this->defender->world_id, 'user_id' => $loser->id]);

        $this->launch(MovementType::Attack, ['axeman' => 100, 'governor' => 2], '12:00:05');
        $this->advanceTo('12:00:05');

        $village = $this->defender->fresh();
        $this->assertSame($this->attacker->user_id, $village->user_id);
        $this->assertSame(25, $village->loyalty);
        $this->assertGreaterThan(400_000, $village->wood); // keine Beute aus dem eigenen Dorf
        $this->assertSame(1, $village->level(Building::Farm));

        // Ein Statthalter ist verbraucht, der Rest steht im neuen Dorf.
        $this->assertSame(1, $this->at($village, $this->attacker)['governor']);
        $this->assertSame(0, Movement::where('type', MovementType::Return)->count());

        // Alles Übrige des alten Besitzers ist verfallen.
        $this->assertSame([], $this->at($friend, $this->defender));
        $this->assertSame(0, $village->buildQueue()->count());
        $this->assertSame(0, Movement::where('home_village_id', $village->id)->where('status', OrderStatus::Active)->count());
        $this->assertSame(0, GameEvent::where('status', EventStatus::Pending)->count());

        // Der Verlierer muss sich erst entscheiden. Beginnt er neu, ist er wieder geschützt.
        $world = $village->world_id;
        $this->actingAs($loser);
        foreach (['/spiel', '/spiel/karte', '/spiel/berichte', "/spiel/dorf/{$village->id}"] as $page) {
            $this->get($page)->assertRedirect("/welten/{$world}/niederlage");
        }
        $this->post("/welten/{$world}")->assertRedirect("/welten/{$world}/niederlage");
        $this->assertSame(0, $loser->allVillages()->count());
        $this->get("/welten/{$world}/niederlage")->assertOk()->assertSee('Game Over')->assertSee('Altheim')->assertSee($this->attacker->user->name);

        $this->post("/welten/{$world}/neustart")->assertRedirect('/spiel');
        $this->post("/welten/{$world}/neustart")->assertRedirect('/spiel');
        $this->assertSame(1, $loser->allVillages()->count());
        $this->post("/welten/{$world}/verlassen")->assertSessionHasErrors('game');
        $this->get("/welten/{$world}/niederlage")->assertRedirect("/welten/{$world}");
        $this->get('/spiel')->assertOk()->assertSee("Dorf von {$loser->name}")->assertSee('Anfängerschutz');
        $this->get("/spiel/dorf/{$village->id}")->assertNotFound();
        // Der Sieger kann zwischen seinen Dörfern wechseln.
        $this->actingAs($this->attacker->user)->get("/spiel/dorf/{$village->id}")->assertOk()->assertSee('Angreiferdorf')->assertSee('25 von 100');
        $this->get('/spiel/truppen')->assertOk()->assertViewHas('village', fn (Village $v) => $v->id === $village->id);
    }

    public function test_abandoned_village_can_be_conquered(): void
    {
        $abandoned = Village::factory()->withBuildings()->create(['user_id' => null, 'x' => 99, 'y' => 99, 'loyalty' => 10]);
        $this->launch(MovementType::Attack, ['governor' => 1], '13:00:00', null, $abandoned);

        $this->advanceTo('13:00:00');

        $this->assertSame($this->attacker->user_id, $abandoned->fresh()->user_id);
        $this->assertDatabaseCount('report_recipients', 1);
    }

    public function test_troops_turn_back_when_the_owner_changed(): void
    {
        $second = $this->village('Zweitdorf', 90, 90, [], $this->attacker->user);
        $friend = $this->village('Freund', 50, 50);
        $this->launch(MovementType::Attack, ['axeman' => 5], '14:00:00', $second);
        $this->launch(MovementType::Support, ['spearman' => 5], '14:00:00', $friend);

        // Inzwischen gehört das Ziel dem Angreifer.
        $this->defender->forceFill(['user_id' => $this->attacker->user_id])->save();
        $this->advanceTo('14:00:00');

        $this->assertSame([], app(Garrison::class)->groupsAt($this->defender->id));
        $this->assertSame(2, Movement::where('type', MovementType::Return)->where('status', OrderStatus::Active)->count());
        $this->assertDatabaseCount('reports', 0);
        $this->advanceTo('16:00:00');
        $this->assertSame(['axeman' => 5], $this->at($second));
        $this->assertSame(['spearman' => 5], $this->at($friend));
    }

    public function test_attack_turns_back_if_target_is_protected_on_arrival(): void
    {
        $this->launch(MovementType::Attack, ['axeman' => 5]);
        $this->protect($this->defender->user, '2026-05-01 13:00:01');

        $this->advanceTo('13:00:00');

        $this->assertDatabaseCount('reports', 0);
        $this->assertSame(1, Movement::where('type', MovementType::Return)->count());
    }

    // --- Berichte und Namen ---

    public function test_reports_are_private_and_can_be_read_and_deleted(): void
    {
        $this->launch(MovementType::Attack, ['axeman' => 5]);
        $this->advanceTo('13:00:00');
        $mine = $this->reportFor($this->attacker);
        $theirs = $this->reportFor($this->defender);

        $this->actingAs($this->attacker->user);
        $this->assertSame(1, $this->attacker->user->unreadReports());
        $this->get('/spiel/berichte')->assertOk()->assertSee('Angriff auf Zieldorf: gewonnen');
        $this->get("/spiel/berichte/{$theirs->id}")->assertNotFound();
        $this->post("/spiel/berichte/{$theirs->id}/loeschen")->assertNotFound();

        $this->get("/spiel/berichte/{$mine->id}")->assertOk();
        $this->assertSame(0, $this->attacker->user->unreadReports());
        $this->post("/spiel/berichte/{$mine->id}/loeschen")->assertRedirect('/spiel/berichte');
        $this->get("/spiel/berichte/{$mine->id}")->assertNotFound();
        // Der Gegner behält sein Exemplar.
        $this->actingAs($this->defender->user)->get("/spiel/berichte/{$theirs->id}")->assertOk();
    }

    public function test_reports_can_be_deleted_from_the_list(): void
    {
        $this->launch(MovementType::Attack, ['axeman' => 5]);
        $this->advanceTo('13:00:00');
        $sample = $this->reportFor($this->attacker);
        $data = $sample->report->data;
        $make = function (Village $village, int $count) use ($data, $sample): array {
            $ids = [];
            for ($i = 0; $i < $count; $i++) {
                $report = Report::forceCreate(['world_id' => $village->world_id, 'type' => 'attack', 'occurred_at' => now()->addSeconds($i), 'data' => $data]);
                $ids[] = ReportRecipient::forceCreate(['report_id' => $report->id, 'user_id' => $village->user_id, 'perspective' => $sample->perspective])->id;
            }

            return $ids;
        };
        $user = $this->attacker->user;
        ReportRecipient::query()->delete();
        $mine = $make($this->attacker, 25);
        $theirs = $make($this->defender, 2);
        $left = fn (): array => ReportRecipient::whereNull('deleted_at')->orderBy('id')->pluck('id')->all();

        $this->actingAs($user)->get('/spiel/berichte')->assertOk()->assertSee('value="'.$mine[24].'"', false)->assertSee('Alle Berichte löschen');
        $this->from('/spiel/berichte')->post('/spiel/berichte/loeschen')->assertSessionHasErrors(['ids' => 'Wähle zuerst Berichte aus.']);
        foreach ([['ids' => 'x'], ['ids' => ['x']], ['ids' => [[1]]], ['ids' => range(1, 21)], ['until' => 'x'], ['until' => '0']] as $bad) {
            $this->post('/spiel/berichte/loeschen', $bad)->assertSessionHasErrors();
        }
        $this->assertCount(27, $left());

        // Fremde Berichte bleiben, auch mit gefälschten Nummern.
        $this->post('/spiel/berichte/loeschen', ['ids' => [$mine[0], $mine[1], $theirs[0]], 'page' => 2])
            ->assertRedirect('/spiel/berichte?page=2')->assertSessionHas('status', '2 Berichte sind gelöscht.');
        $this->assertSame([...array_slice($mine, 2), ...$theirs], $left());

        // Danach ist Seite 2 leer, es geht auf Seite 1 weiter.
        $this->post('/spiel/berichte/loeschen', ['ids' => array_slice($mine, 2, 3), 'page' => 2]);
        $this->get('/spiel/berichte?page=2')->assertRedirect('/spiel/berichte?page=1');
        $this->get('/spiel/berichte?page=1')->assertSee('3 Berichte sind gelöscht.')->assertDontSee('Alle Berichte löschen');

        // Was nach dem Öffnen der Seite dazukam, bleibt.
        $this->post('/spiel/berichte/loeschen', ['until' => $mine[23]])->assertSessionHas('status', '19 Berichte sind gelöscht.');
        $this->assertSame([$mine[24], ...$theirs], $left());

        // Berichte einer anderen Welt bleiben ebenfalls.
        Report::whereKey(ReportRecipient::find($mine[24])->report_id)->update(['world_id' => World::forceCreate(['name' => 'Andere', 'speed' => 1, 'abandoned_speed' => 1, 'is_open' => true])->id]);
        $this->post('/spiel/berichte/loeschen', ['ids' => [$mine[24]]]);
        $this->post('/spiel/berichte/loeschen', ['until' => 999999]);
        $this->assertSame([$mine[24], ...$theirs], $left());
    }

    public function test_village_names_are_checked(): void
    {
        $url = "/spiel/dorf/{$this->attacker->id}/umbenennen";
        $this->actingAs($this->attacker->user);

        foreach (['St. Björn-am See', "D'Orf 2", '★ Burg #1 ★', '<b>x</b>', '---', '[NW] 100% & mehr!', '🏰👨‍👩‍👧 Heim ❤️', 'Orléans 東京'] as $name) {
            $this->post($url, ['name' => $name])->assertSessionHasNoErrors();
            $this->assertSame($name, $this->attacker->fresh()->name);
        }
        // Steuerzeichen, unsichtbare und leere Zeichen, umgedrehte Schrift, gestapelte Akzente
        foreach (['', 'ab', str_repeat('a', 41), "Do\nrf", "Do\u{200B}rf", "Do\u{202E}rf", "Do\u{200D}rf", "\u{3164}\u{3164}\u{3164}", "\u{2800}\u{2800}\u{2800}", "Do\u{301}\u{301}\u{301}rf"] as $name) {
            $this->post($url, ['name' => $name])->assertSessionHasErrors('name');
        }
        // Zeichen aus HTML bleiben Text.
        $this->post($url, ['name' => '<b>x</b>']);
        foreach (['/spiel/doerfer', "/spiel/dorf/{$this->attacker->id}", "/spiel/karte/dorf/{$this->attacker->id}"] as $page) {
            $this->get($page)->assertSee('<b>x</b>')->assertDontSee('<b>x</b>', false);
        }
        $this->actingAs($this->defender->user)->post($url, ['name' => 'Gekapert'])->assertNotFound();
    }
}
