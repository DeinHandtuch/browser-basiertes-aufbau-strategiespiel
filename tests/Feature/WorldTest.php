<?php

namespace Tests\Feature;

use App\Enums\Building;
use App\Enums\EventType;
use App\Enums\Resource;
use App\Enums\UserRole;
use App\Game\AbandonedGrowth;
use App\Game\Events\EventProcessor;
use App\Game\Garrison;
use App\Game\Trade\Market;
use App\Game\VillageFounder;
use App\Game\Worlds;
use App\Game\WorldSettings;
use App\Models\BuildOrder;
use App\Models\Conversation;
use App\Models\GameEvent;
use App\Models\Movement;
use App\Models\Report;
use App\Models\Tribe;
use App\Models\User;
use App\Models\Village;
use App\Models\World;
use App\Models\WorldPlayer;
use App\Moderation\AccountDeletion;
use App\Social\Tribes;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WorldTest extends TestCase
{
    use RefreshDatabase;

    private World $slow;

    private World $fast;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-05-01 12:00:00.000');
        $this->slow = World::sole();
        $this->fast = $this->world('Eilwelt', 10);
    }

    private function world(string $name, float $speed, bool $open = true, float $growth = 1): World
    {
        return World::forceCreate(['name' => $name, 'speed' => $speed, 'abandoned_speed' => $growth, 'is_open' => $open]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, int>  $levels
     */
    private function village(World $world, array $data = [], array $levels = []): Village
    {
        $village = Village::factory()->withBuildings($levels)->create(['world_id' => $world->id, ...$data]);
        if ($village->user_id !== null) {
            WorldPlayer::insertOrIgnore(['world_id' => $world->id, 'user_id' => $village->user_id]);
        }

        return $village;
    }

    private function admin(): static
    {
        return $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))->withSession(['auth.password_confirmed_at' => time()]);
    }

    // --- Niederlage ---

    public function test_defeated_players_can_leave_a_world_and_join_again(): void
    {
        $this->fast->forceFill(['is_open' => false])->save();
        $heir = $this->village($this->slow)->user;
        $loser = $this->village($this->slow)->user;
        app(Tribes::class)->found($loser, 'Die Letzten', 'DL', null);
        $tribe = Tribe::sole();
        DB::table('tribe_members')->insert(['world_id' => $this->slow->id, 'tribe_id' => $tribe->id, 'user_id' => $heir->id, 'role' => 'member', 'joined_at' => now()]);
        $path = "/welten/{$this->slow->id}";

        // Mit Dorf gibt es nichts zu entscheiden, Fremde geht es nichts an.
        $this->actingAs($loser)->get("{$path}/niederlage")->assertRedirect($path);
        $this->post("{$path}/verlassen")->assertSessionHasErrors('game');
        foreach (['neustart', 'verlassen'] as $action) {
            $this->actingAs(User::factory()->create())->post("{$path}/{$action}")->assertNotFound();
        }

        Village::where('user_id', $loser->id)->update(['user_id' => $heir->id]);
        $this->actingAs($loser)->get("{$path}/niederlage")->assertOk()->assertSee('kein Dorf mehr')->assertSee('Du verlässt auch den Stamm Die Letzten.');
        $this->post("{$path}/verlassen")->assertRedirect('/')->assertSessionHasNoErrors();

        // Der Stamm bekommt eine neue Anführung, und der Spieler zählt nicht mehr mit.
        $this->assertSame([$heir->id => 'leader'], DB::table('tribe_members')->pluck('role', 'user_id')->all());
        $this->assertSame(1, $this->slow->players()->count());
        $this->get('/')->assertOk()->assertSee('Welt 1: beitreten')->assertDontSee('Deine Dörfer');

        // Kein Aufruf führt ihn von selbst zurück, auch nicht als einzige offene Welt.
        foreach (['/spiel', '/spiel/karte'] as $page) {
            $this->get($page)->assertRedirect('/');
        }
        $this->get("{$path}/niederlage")->assertNotFound();
        $this->assertSame(0, $loser->allVillages()->count());

        // Auf Wunsch schon, außer die Welt ist inzwischen geschlossen.
        $this->slow->forceFill(['is_open' => false])->save();
        $this->post($path)->assertSessionHasErrors('game');
        $this->slow->forceFill(['is_open' => true])->save();
        $this->post($path)->assertRedirect('/spiel')->assertSessionHasNoErrors();
        $this->get('/spiel')->assertOk()->assertSee("Dorf von {$loser->name}");
        $this->assertSame(2, $this->slow->players()->count());
    }

    // --- Beitreten und wechseln ---

    public function test_new_players_choose_and_get_one_village_per_world(): void
    {
        $this->actingAs($user = User::factory()->create(['name' => 'Gustav']));
        $this->get('/spiel')->assertRedirect('/');
        $this->get('/spiel/karte')->assertRedirect('/');
        $this->get('/konto')->assertOk()->assertDontSee('Rangliste');
        $this->get('/welten')->assertRedirect('/');
        $this->get('/')->assertOk()->assertSee('Wähle deine Welt')->assertSee('Eilwelt')->assertSee('10x');
        $this->assertDatabaseCount('villages', 0);

        foreach ([1, 2] as $ignored) {
            $this->post("/welten/{$this->fast->id}")->assertRedirect('/spiel');
            $this->post("/welten/{$this->slow->id}")->assertRedirect('/spiel');
        }
        $this->assertSame(1, $this->slow->players()->count());
        $this->assertSame([$this->slow->id, $this->fast->id], $user->allVillages()->orderBy('world_id')->pluck('world_id')->all());

        // Der Schutz richtet sich nach dem Tempo jeder Welt.
        $until = WorldPlayer::pluck('protected_until', 'world_id');
        $this->assertTrue($until[$this->slow->id]->equalTo(now()->addHours(72)));
        $this->assertTrue($until[$this->fast->id]->equalTo(now()->addMinutes(432)));
    }

    public function test_single_open_world_needs_no_choice(): void
    {
        $this->fast->forceFill(['is_open' => false])->save();
        $user = User::factory()->create();

        $this->actingAs($user)->get('/spiel')->assertOk();
        $this->assertSame($this->slow->id, $user->allVillages()->sole()->world_id);
        $this->get('/')->assertDontSee('Eilwelt');
        $this->get("/welten/{$this->fast->id}")->assertNotFound();
        $this->post("/welten/{$this->fast->id}")->assertSessionHasErrors('game');
        $this->post('/welten/999')->assertNotFound();
        $this->assertDatabaseCount('villages', 1);
    }

    public function test_opening_a_village_switches_the_world(): void
    {
        $a = $this->village($this->slow, ['name' => 'Altdorf']);
        $b = $this->village($this->fast, ['name' => 'Eildorf', 'user_id' => $a->user_id]);
        $this->actingAs($a->user);

        $this->get("/spiel/dorf/{$a->id}")->assertOk()->assertSee('Altdorf')->assertDontSee('Eildorf');
        $this->get("/spiel/dorf/{$b->id}")->assertOk()->assertSee('Eildorf')->assertDontSee('Altdorf');
        $this->get('/spiel')->assertSee('Eildorf');
        // Ein Verweis auf ein fremdes Dorf wechselt nicht.
        $this->get('/spiel/dorf/'.$this->village($this->slow)->id)->assertNotFound();
        $this->get('/spiel')->assertSee('Eildorf');
    }

    // --- Tempo ---

    public function test_each_world_runs_at_its_own_speed(): void
    {
        $data = ['wood' => 900_000, 'clay' => 900_000, 'iron' => 900_000];
        $a = $this->village($this->slow, $data);
        $b = $this->village($this->fast, $data);
        foreach ([$a, $b] as $village) {
            $this->actingAs($village->user)->post("/spiel/dorf/{$village->id}/bauen", ['building' => 'woodcutter', 'level' => 2])->assertSessionHasNoErrors();
        }
        // 12 Minuten in der langsamen, 72 Sekunden in der schnellen Welt
        $this->assertSame('12:12:00', $a->buildQueue()->sole()->finishes_at->format('H:i:s'));
        $this->assertSame('12:01:12', $b->buildQueue()->sole()->finishes_at->format('H:i:s'));

        // Ein einziger Lauf verarbeitet beide Welten und rechnet jede in ihrem Tempo ab.
        app(Worlds::class)->use($this->slow);
        Carbon::setTestNow('2026-05-01 12:12:00.000');
        $this->assertSame(2, app(EventProcessor::class)->processDue(now()));
        $this->assertSame($this->slow->id, app(Worlds::class)->id());

        [$a, $b] = [$a->fresh(), $b->fresh()];
        $this->assertSame(858_000, $a->wood); // 900 - 50 + 12 min x 40/Std
        $this->assertSame(858_000, $b->wood); // 900 - 50 + 72 s x 400/Std
        $this->assertSame(858_000 + 82_800, $b->stockAt(Resource::Wood, now())); // 10,8 min x 460/Std
    }

    public function test_combat_and_loyalty_use_the_speed_of_the_village(): void
    {
        $slow = $this->village($this->slow, ['loyalty' => 50]);
        $fast = $this->village($this->fast, ['loyalty' => 50]);

        $this->assertSame(52, $slow->loyaltyAt(now()->addHours(2)));
        $this->assertSame(70, $fast->loyaltyAt(now()->addHours(2)));
    }

    // --- Trennung ---

    public function test_worlds_share_coordinates_but_not_their_maps(): void
    {
        $a = $this->village($this->slow, ['name' => 'Altdorf', 'x' => 10, 'y' => 10]);
        $this->village($this->fast, ['name' => 'Eildorf', 'x' => 10, 'y' => 10]);
        $near = $this->village($this->fast, ['name' => 'Eilnachbar', 'x' => 11, 'y' => 10]);

        $this->actingAs($a->user)->get('/spiel/karte')->assertOk()->assertSee('Altdorf')->assertDontSee('Eildorf')->assertDontSee('Eilnachbar');
        $this->get("/spiel/karte/dorf/{$near->id}")->assertNotFound();
        $this->get("/spiel/dorf/{$a->id}/senden/{$near->id}")->assertNotFound();
    }

    public function test_nothing_crosses_between_worlds(): void
    {
        $rich = ['wood' => 900_000, 'clay' => 900_000, 'iron' => 900_000];
        $a = $this->village($this->slow, [...$rich, 'x' => 1, 'y' => 1], ['market' => 5]);
        $b = $this->village($this->fast, [...$rich, 'x' => 2, 'y' => 1], ['market' => 5]);
        app(Garrison::class)->add($a->id, $a->id, ['axeman' => 5]);
        $offer = app(Worlds::class)->run($this->fast, fn () => app(Market::class)->offer($b, Resource::Wood, 100, Resource::Clay, 100, 1, CarbonImmutable::now()));

        $this->actingAs($a->user);
        foreach (['attack', 'support'] as $type) {
            $this->post("/spiel/dorf/{$a->id}/senden/{$b->id}", ['type' => $type, 'units' => ['axeman' => 5]])->assertNotFound();
        }
        $this->post("/spiel/dorf/{$a->id}/markt/senden", ['x' => 2, 'y' => 1, 'goods' => ['wood' => 100]])->assertSessionHasErrors('x');
        $this->get("/spiel/dorf/{$a->id}/markt")->assertOk()->assertSee('Gerade bietet niemand');
        $this->post("/spiel/dorf/{$a->id}/markt/angebot/{$offer->id}/annehmen", ['take' => 1])->assertNotFound();

        $this->assertSame(0, Movement::count());
        $this->assertDatabaseCount('trade_transports', 0);
        $this->assertSame(['axeman' => 5], app(Garrison::class)->at($a->id, $a->id));
    }

    public function test_tribes_and_rankings_are_separate(): void
    {
        $a = $this->village($this->slow, ['points' => 111]);
        $this->village($this->fast, ['points' => 7777, 'user_id' => $a->user_id]);
        $this->actingAs($a->user);

        // Derselbe Name in beiden Welten, und in jeder Welt ein eigener Stamm.
        foreach ([$this->slow, $this->fast] as $world) {
            $this->post("/welten/{$world->id}");
            $this->post('/spiel/stamm/gruenden', ['name' => 'Die Eiche', 'tag' => 'EI'])->assertSessionHasNoErrors();
        }
        $this->get('/spiel/rangliste')->assertSee('7.777')->assertDontSee('111');
        $this->get('/spiel/rangliste/staemme')->assertSee('7.777')->assertDontSee('111');

        $this->post("/welten/{$this->slow->id}");
        $this->get('/spiel/rangliste')->assertSee('111')->assertDontSee('7.777');
        $this->get('/spiel/rangliste/staemme')->assertSee('111')->assertDontSee('7.777');
        $this->get("/spiel/spieler/{$a->user_id}")->assertSee('111')->assertDontSee('7.777');
        $this->get('/spiel/stamm/'.Tribe::where('world_id', $this->fast->id)->value('id'))->assertNotFound();
    }

    public function test_invitations_count_only_in_their_world(): void
    {
        $leader = $this->village($this->fast)->user;
        $guest = $this->village($this->slow)->user;
        app(Worlds::class)->run($this->fast, function () use ($leader, $guest): void {
            app(Tribes::class)->found($leader, 'Eile', 'EL', null);
            app(Tribes::class)->invite($leader, $guest);
        });
        $invitation = Tribe::sole()->invitations()->sole()->id;

        $this->actingAs($guest)->get('/spiel/stamm')->assertOk()->assertDontSee('Eile');
        $this->post("/spiel/stamm/einladung/{$invitation}/annehmen")->assertSessionHasErrors('game');

        $this->post("/welten/{$this->fast->id}");
        $this->get('/spiel/stamm')->assertSee('Eile');
        $this->post("/spiel/stamm/einladung/{$invitation}/annehmen")->assertSessionHasNoErrors();
    }

    public function test_reports_appear_only_in_their_world_but_messages_everywhere(): void
    {
        $a = $this->village($this->fast, ['x' => 1, 'y' => 1]);
        $b = $this->village($this->fast, ['x' => 1, 'y' => 2, 'name' => 'Eilziel']);
        $this->village($this->slow, ['user_id' => $a->user_id]);
        app(Worlds::class)->use($this->fast);
        app(Garrison::class)->add($a->id, $a->id, ['axeman' => 5]);
        $this->actingAs($a->user)->post("/spiel/dorf/{$a->id}/senden/{$b->id}", ['type' => 'attack', 'units' => ['axeman' => 5]])->assertSessionHasNoErrors();
        // 18 Minuten je Feld, zehnfaches Tempo
        $this->assertSame('12:01:48', Movement::sole()->arrives_at->format('H:i:s'));
        Carbon::setTestNow('2026-05-01 12:01:48.000');
        app(EventProcessor::class)->processDue(now());
        $this->assertSame($this->fast->id, Report::sole()->world_id);
        $this->post('/spiel/nachrichten', ['to' => $b->user->name, 'subject' => 'Gruss', 'body' => 'x'])->assertSessionHasNoErrors();

        $this->get('/spiel/berichte')->assertSee('Eilziel');
        $this->post("/welten/{$this->slow->id}");
        $this->get('/spiel/berichte')->assertOk()->assertDontSee('Eilziel');
        $this->assertSame(0, app(Worlds::class)->run($this->slow, fn () => $a->user->unreadReports()));
        $this->get('/spiel/nachrichten/'.Conversation::sole()->id)->assertOk()->assertSee('Gruss');
    }

    public function test_attacking_ends_protection_only_in_that_world(): void
    {
        $a = $this->village($this->slow);
        $b = $this->village($this->slow);
        WorldPlayer::insert(['world_id' => $this->fast->id, 'user_id' => $a->user_id]);
        WorldPlayer::where('user_id', $a->user_id)->update(['protected_until' => now()->addDay()]);
        app(Garrison::class)->add($a->id, $a->id, ['axeman' => 1]);

        $this->actingAs($a->user)->get("/spiel/dorf/{$a->id}")->assertSee('Anfängerschutz');
        $this->post("/spiel/dorf/{$a->id}/senden/{$b->id}", ['type' => 'attack', 'units' => ['axeman' => 1]])->assertSessionHasNoErrors();
        $this->assertSame([$this->fast->id], WorldPlayer::where('user_id', $a->user_id)->whereNotNull('protected_until')->pluck('world_id')->all());
    }

    public function test_deleting_an_account_clears_every_world(): void
    {
        $a = $this->village($this->slow);
        $b = $this->village($this->fast, ['user_id' => $a->user_id]);
        foreach ([$this->slow, $this->fast] as $world) {
            app(Worlds::class)->run($world, fn () => app(Tribes::class)->found($a->user, 'Allein', 'AL', null));
        }

        app(AccountDeletion::class)->delete($a->user);

        $this->assertModelMissing($a->user);
        $this->assertSame([null, null], [$a->fresh()->user_id, $b->fresh()->user_id]);
        $this->assertDatabaseCount('tribes', 0);
        $this->assertDatabaseCount('world_players', 0);
    }

    // --- Verwaltung ---

    public function test_admin_creates_changes_and_deletes_worlds(): void
    {
        $this->admin();
        $new = ['name' => 'Turbo', 'speed' => '2.5', 'abandoned_speed' => '3', 'is_open' => '1', 'goal' => 'none'];
        $this->post('/verwaltung/welten', $new)->assertRedirect('/verwaltung/welten')->assertSessionHasNoErrors();
        $turbo = World::firstWhere('name', 'Turbo');
        $this->assertSame([2.5, 3.0, true], [$turbo->speed, $turbo->abandoned_speed, $turbo->is_open]);
        // Leere Felder richten sich nach der Geschwindigkeit.
        $this->assertSame([2.5, 2.5, 28.8], [$turbo->troop_speed, $turbo->loyalty_per_hour, $turbo->protection_hours]);
        $this->assertSame([3, null], [$turbo->abandoned_per_player, $turbo->max_players]);
        $this->assertSame(40, Village::where('world_id', $turbo->id)->whereNull('user_id')->count());
        $this->get('/verwaltung/welten')->assertOk()->assertSee('2,5x')->assertSee('alle 1:36:00 Std.');

        foreach ([['name' => 'Turbo'], ['speed' => '0'], ['speed' => '5000.01'], ['protection_hours' => '-1'], ['protection_hours' => '8761'], ['speed' => 'x'], ['abandoned_speed' => '-1'], ['troop_speed' => '0'], ['troop_speed' => '5001'], ['loyalty_per_hour' => '-1'], ['loyalty_per_hour' => 'x'], ['abandoned_per_player' => '-1'], ['abandoned_per_player' => '1.5'], ['max_players' => '0'], ['max_players' => 'x'], ['name' => '<b>x</b>'], ['name' => ['x']]] as $bad) {
            $this->post('/verwaltung/welten', [...$new, 'name' => 'Andere', ...$bad])->assertSessionHasErrors();
        }

        $this->post("/verwaltung/welten/{$turbo->id}", ['name' => 'Turbo 2', 'abandoned_speed' => '0', 'speed' => '5000', 'protection_hours' => '12.5', 'troop_speed' => '4', 'loyalty_per_hour' => '0.5', 'abandoned_per_player' => '7', 'max_players' => ''])->assertSessionHasNoErrors();
        $turbo->refresh();
        $this->assertSame(['Turbo 2', 5000.0, 12.5, 4.0, 0.5, 0.0, false], [$turbo->name, $turbo->speed, $turbo->protection_hours, $turbo->troop_speed, $turbo->loyalty_per_hour, $turbo->abandoned_speed, $turbo->is_open]);

        $this->assertSame([7, null], [$turbo->abandoned_per_player, $turbo->max_players]);

        $this->village($this->fast);
        foreach ([[], ['confirm' => 'eilwelt'], ['confirm' => ['Eilwelt']]] as $wrong) {
            $this->post("/verwaltung/welten/{$this->fast->id}/loeschen", $wrong)->assertSessionHasErrors('game');
        }
        $this->post("/verwaltung/welten/{$turbo->id}/loeschen", ['confirm' => 'Turbo 2'])->assertSessionHasNoErrors();
        $this->assertModelMissing($turbo);
        $this->assertModelExists($this->fast);
        $this->assertDatabaseCount('admin_actions', 3);
    }

    /** @param array<string, mixed> $data */
    private function change(World $world, array $data): void
    {
        $this->admin()->post("/verwaltung/welten/{$world->id}", [...$world->fresh()->only(['name', 'speed', 'troop_speed', 'loyalty_per_hour', 'protection_hours', 'abandoned_speed', 'abandoned_per_player']), 'is_open' => 1, ...$data])->assertSessionHasNoErrors();
        app(Worlds::class)->forget();
    }

    public function test_changing_the_speed_does_not_reach_into_the_past(): void
    {
        $village = $this->village($this->slow, ['loyalty' => 50, 'loyalty_at' => now()]);
        $other = $this->village($this->fast);
        $wood = fn (Village $v): int => intdiv($v->fresh()->stockAt(Resource::Wood, now()), 1000);
        $start = $wood($village);
        $startOther = $wood($other);

        $this->travel(2)->hours();
        $this->assertSame($start + 80, $wood($village));
        $this->change($this->slow, ['speed' => 10]);
        $this->assertSame($start + 80, $wood($village));
        $this->travel(30)->minutes();
        $this->assertSame($start + 80 + 200, $wood($village));

        // Zurück auf langsam: Der Ertrag aus der schnellen Zeit bleibt.
        $this->change($this->slow, ['speed' => 0.5]);
        $this->assertSame($start + 280, $wood($village));
        $this->travel(30)->minutes();
        $this->assertSame($start + 290, $wood($village));

        // Zustimmung und die andere Welt laufen unverändert weiter.
        $this->assertSame(53, $village->fresh()->loyaltyAt(now()));
        $this->assertSame($startOther + 1200, $wood($other));
    }

    public function test_running_orders_keep_their_time_when_the_speed_changes(): void
    {
        $village = $this->village($this->slow, ['wood' => 1_000_000, 'clay' => 1_000_000, 'iron' => 1_000_000]);
        $this->actingAs($village->user)->post("/spiel/dorf/{$village->id}/bauen", ['building' => 'woodcutter', 'level' => 2])->assertSessionHasNoErrors();
        $first = BuildOrder::sole();
        $this->change($this->slow, ['speed' => 5000]);
        $this->assertEquals($first->finishes_at, $first->fresh()->finishes_at);

        $this->actingAs($village->user)->post("/spiel/dorf/{$village->id}/bauen", ['building' => 'clay_pit', 'level' => 2])->assertSessionHasNoErrors();
        $second = BuildOrder::latest('id')->first();
        $this->assertSame(144, (int) $second->starts_at->diffInMilliseconds($second->finishes_at)); // 720 s / 5000
        $this->travelTo($second->finishes_at);
        $this->get('/spiel')->assertOk();
        $this->assertSame([2, 2], [$village->fresh()->level(Building::Woodcutter), $village->fresh()->level(Building::ClayPit)]);
    }

    /** Wird während des Umstellens etwas fällig, muss es danach noch zu seinem Zeitpunkt abgerechnet werden. */
    public function test_an_event_due_during_the_change_is_still_processed(): void
    {
        $village = $this->village($this->slow, ['wood' => 1_000_000, 'clay' => 1_000_000, 'iron' => 1_000_000]);
        $this->actingAs($village->user)->post("/spiel/dorf/{$village->id}/bauen", ['building' => 'woodcutter', 'level' => 2])->assertSessionHasNoErrors();
        $this->travel(5)->hours();

        // Ohne Nachholen, als wäre der Auftrag erst nach dem Nachholen fällig geworden.
        $events = $this->partialMock(EventProcessor::class, fn ($mock) => $mock->shouldReceive('processDue')->andReturn(0));
        (new WorldSettings($events, app(Worlds::class)))->update($this->slow->id, [...$this->slow->only(['name', 'loyalty_per_hour']), 'speed' => 2]);
        $this->app->forgetInstance(EventProcessor::class);
        $this->app->offsetUnset(EventProcessor::class);

        $this->assertEquals(BuildOrder::sole()->finishes_at, $village->fresh()->resources_at);
        $this->assertSame(1, app(EventProcessor::class)->processDue(now()));
        $this->assertSame(2, $village->fresh()->level(Building::Woodcutter));
        $this->assertDatabaseMissing('game_events', ['status' => 'pending']);
    }

    public function test_protection_can_be_set_per_world(): void
    {
        $this->travelTo(now()->startOfSecond());
        $join = function (): ?string {
            $user = User::factory()->create();
            $this->actingAs($user)->post("/welten/{$this->slow->id}")->assertSessionHasNoErrors();

            return WorldPlayer::where('user_id', $user->id)->sole()->protected_until?->toDateTimeString();
        };
        $this->change($this->slow, ['protection_hours' => 1.5]);
        $first = $join();
        $this->assertSame(now()->addMinutes(90)->toDateTimeString(), $first);

        // Das Tempo ändert daran nichts, und wer schon geschützt ist, bleibt es.
        $this->change($this->slow, ['speed' => 100]);
        $this->assertSame($first, $join());
        $this->change($this->slow, ['protection_hours' => 0]);
        $this->assertSame(now()->toDateTimeString(), $join());
        $this->get('/spiel')->assertOk()->assertDontSee('Anfängerschutz gilt');
        $this->assertSame(2, WorldPlayer::where('protected_until', $first)->count());
        $this->get("/welten/{$this->slow->id}")->assertSee('keiner');
    }

    public function test_a_full_world_takes_no_new_players(): void
    {
        $this->fast->forceFill(['max_players' => 1])->save();
        [$first, $second] = User::factory(2)->create();

        $this->actingAs($first)->post("/welten/{$this->fast->id}")->assertSessionHasNoErrors();
        $this->get('/')->assertSee('1 von 1')->assertDontSee('Voll</button>', false);
        // Wer schon dabei ist, darf auch ohne Dorf neu anfangen.
        Village::where('user_id', $first->id)->delete();
        $this->post("/welten/{$this->fast->id}/neustart")->assertSessionHasNoErrors();
        $this->assertSame(1, $first->allVillages()->count());

        $this->actingAs($second)->get('/')->assertSee('Voll</button>', false);
        $this->get("/welten/{$this->fast->id}")->assertOk()->assertSee('Diese Welt ist voll.')->assertDontSee('Dieser Welt beitreten');
        $this->post("/welten/{$this->fast->id}")->assertSessionHasErrors(['game' => 'Diese Welt ist voll.']);
        $this->assertSame(0, $second->allVillages()->count());
        $this->assertSame(1, $this->fast->players()->count());

        // Ist die einzige offene Welt voll, geht es zur Startseite statt ins Spiel.
        $this->slow->forceFill(['is_open' => false])->save();
        $this->get('/spiel')->assertRedirect('/');

        $this->fast->forceFill(['max_players' => 2])->save();
        $this->get('/spiel')->assertOk();
    }

    public function test_barbarians_per_player_differ_by_world(): void
    {
        config(['game.world.abandoned.initial' => 1]);
        $this->slow->forceFill(['abandoned_per_player' => 0])->save();
        $this->fast->forceFill(['abandoned_per_player' => 4])->save();
        foreach ([[$this->slow, 1], [$this->fast, 9]] as [$world, $expected]) {
            $this->village($world);
            $this->village($world);
            $this->assertSame($expected, app(Worlds::class)->run($world, fn (): int => app(VillageFounder::class)->replenishAbandoned()));
        }
        // Ein kleinerer Wert entfernt nichts.
        $this->fast->forceFill(['abandoned_per_player' => 1])->save();
        $this->assertSame(0, app(Worlds::class)->run($this->fast, fn (): int => app(VillageFounder::class)->replenishAbandoned()));
    }

    public function test_troops_can_be_faster_than_the_economy(): void
    {
        $this->slow->forceFill(['troop_speed' => 6])->save();
        $from = $this->village($this->slow, ['x' => 10, 'y' => 10]);
        $to = $this->village($this->slow, ['x' => 10, 'y' => 11]);
        app(Garrison::class)->add($from->id, $from->id, ['spearman' => 1]);

        $this->actingAs($from->user)->post("/spiel/dorf/{$from->id}/senden/{$to->id}", ['type' => 'support', 'units' => ['spearman' => 1]])->assertSessionHasNoErrors();

        $this->assertSame('12:03:00', Movement::sole()->arrives_at->format('H:i:s')); // 18 Minuten / 6
        $this->assertSame(40_000, $from->fresh()->stockAt(Resource::Wood, now()->addHour()));
    }

    public function test_changing_the_loyalty_rate_does_not_reach_into_the_past(): void
    {
        $village = $this->village($this->slow, ['loyalty' => 50]);
        $other = $this->village($this->fast, ['loyalty' => 50]);
        $save = fn (string $rate) => $this->admin()->post("/verwaltung/welten/{$this->slow->id}", ['name' => 'Welt 1', 'abandoned_speed' => 1, 'troop_speed' => 1, 'loyalty_per_hour' => $rate, 'speed' => 1, 'protection_hours' => 72, 'abandoned_per_player' => 3, 'is_open' => 1])->assertSessionHasNoErrors();
        $loyalty = function (Village $village): int {
            app(Worlds::class)->forget();

            return $village->fresh()->loyaltyAt(now());
        };

        Carbon::setTestNow('2026-05-01 14:00:00');
        $save('10');
        $this->assertSame(52, $loyalty($village));
        Carbon::setTestNow('2026-05-01 15:00:00');
        $this->assertSame(62, $loyalty($village));

        $save('0');
        Carbon::setTestNow('2026-05-03 15:00:00');
        $this->assertSame(62, $loyalty($village));
        $fresh = $village->fresh();
        $fresh->settle(now());
        $this->assertSame(62, $fresh->loyalty);

        // Die Pause zählt auch später nicht mit.
        $save('1');
        Carbon::setTestNow('2026-05-03 16:00:00');
        $this->assertSame(63, $loyalty($village));
        $this->assertSame(50, $other->fresh()->loyalty);
    }

    public function test_the_game_menu_appears_only_inside_a_world(): void
    {
        $village = $this->village($this->slow);
        $this->actingAs($village->user);

        foreach (['/spiel', '/spiel/karte', '/spiel/rangliste'] as $url) {
            $this->get($url)->assertOk()->assertSee('class="gamenav"', false)->assertSee('Welt wechseln, gerade Welt 1');
        }
        foreach (['/', '/konto', '/rundmeldungen', "/welten/{$this->slow->id}", '/impressum'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('class="gamenav"', false);
        }
        $this->get('/konto')->assertSee('Spielen</a>', false);
    }

    public function test_the_last_world_stays(): void
    {
        $this->fast->delete();
        $this->admin()->post("/verwaltung/welten/{$this->slow->id}/loeschen", ['confirm' => $this->slow->name])->assertSessionHasErrors('game');
        $this->assertModelExists($this->slow);
    }

    public function test_deleting_a_world_removes_everything_in_it_and_nothing_else(): void
    {
        $rich = ['wood' => 900_000, 'clay' => 900_000, 'iron' => 900_000];
        $levels = ['market' => 5, 'barracks' => 1, 'storage' => 5, 'farm' => 5];
        $a = $this->village($this->fast, [...$rich, 'x' => 1, 'y' => 1], $levels);
        $b = $this->village($this->fast, [...$rich, 'x' => 1, 'y' => 2], $levels);
        $kept = $this->village($this->slow, [...$rich, 'user_id' => $a->user_id], $levels);

        foreach ([[$this->fast, $a], [$this->slow, $kept]] as [$world, $village]) {
            app(Worlds::class)->use($world);
            app(Garrison::class)->add($village->id, $village->id, ['axeman' => 5]);
            $this->actingAs($a->user)->post("/welten/{$world->id}");
            $this->post("/spiel/dorf/{$village->id}/bauen", ['building' => 'farm', 'level' => 6])->assertSessionHasNoErrors();
            $this->post("/spiel/dorf/{$village->id}/rekrutieren", ['unit' => 'spearman', 'amount' => 1])->assertSessionHasNoErrors();
            $this->post('/spiel/stamm/gruenden', ['name' => 'Die Eiche', 'tag' => 'EI'])->assertSessionHasNoErrors();
        }
        $this->post("/spiel/dorf/{$a->id}/senden/{$b->id}", ['type' => 'attack', 'units' => ['axeman' => 5]])->assertSessionHasNoErrors();
        $this->post("/spiel/dorf/{$a->id}/markt/senden", ['x' => 1, 'y' => 2, 'goods' => ['wood' => 100]])->assertSessionHasNoErrors();
        $this->assertSame(6, GameEvent::count());

        $admin = $this->admin();
        $admin->post("/verwaltung/welten/{$this->fast->id}/loeschen", ['confirm' => 'Eilwelt'])->assertSessionHasNoErrors();

        $this->assertModelMissing($this->fast);
        $this->assertSame([$kept->id], Village::whereNotNull('user_id')->pluck('id')->all());
        $this->assertSame(['movements' => 0, 'trade_transports' => 0, 'tribes' => 1, 'build_orders' => 1, 'recruitment_orders' => 1, 'world_players' => 1],
            collect(['movements', 'trade_transports', 'tribes', 'build_orders', 'recruitment_orders', 'world_players'])->mapWithKeys(fn (string $t): array => [$t => DB::table($t)->count()])->all());
        $this->assertDatabaseCount('users', 3);

        // Die andere Welt läuft ungestört weiter, der Spieler landet wieder dort.
        Carbon::setTestNow(now()->addDay());
        $this->assertSame(2, app(EventProcessor::class)->processDue(now()));
        $this->assertSame(0, GameEvent::where('status', '<>', 'done')->count());
        $this->assertSame(6, $kept->fresh()->level(Building::Farm));
        $this->actingAs($a->user)->get('/spiel')->assertOk()->assertSee($kept->name);
        $this->get('/')->assertOk()->assertDontSee('Eilwelt');
    }

    public function test_world_info_uses_the_rules_of_that_world(): void
    {
        $a = $this->village($this->slow, ['points' => 4321, 'name' => 'Altdorf']);
        $this->village($this->fast, ['points' => 9876]);

        $this->actingAs($a->user)->get("/welten/{$this->fast->id}")->assertOk()
            ->assertSee('Geschwindigkeit 10x')->assertSee('7,2 Std.')->assertSee('400 Holz je Std.')->assertSee('0:01:48 Std.')
            ->assertSee('400.000 je Rohstoff')->assertSee('um 25 bis 33')->assertSee('9.876')->assertDontSee('4.321')
            ->assertSee('Spielen</a>', false)->assertDontSee('class="gamenav"', false);
        $this->get("/welten/{$this->slow->id}")->assertSee('72 Std.')->assertSee('4.321')->assertDontSee('9.876');
        $this->get('/welten/999')->assertNotFound();
    }

    public function test_start_page_for_guests_and_unverified_players(): void
    {
        $this->world('Geheim', 1, open: false);

        $this->get('/')->assertOk()->assertSee('Dorf gründen')->assertSee('Eilwelt')->assertDontSee('Geheim')->assertDontSee('Beitreten');
        $this->get("/welten/{$this->fast->id}")->assertRedirect('/anmelden');
        $this->actingAs(User::factory()->unverified()->create())->get('/')->assertOk()->assertSee('Bestätige zuerst')->assertDontSee('Beitreten');
    }

    public function test_only_admins_manage_worlds(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Moderator]))->withSession(['auth.password_confirmed_at' => time()]);
        $this->get('/verwaltung')->assertOk()->assertDontSee('/verwaltung/welten');
        $this->get('/verwaltung/welten')->assertNotFound();
        $this->post('/verwaltung/welten', ['name' => 'Meine', 'speed' => 1, 'abandoned_speed' => 1])->assertNotFound();
        $this->post("/verwaltung/welten/{$this->fast->id}/loeschen")->assertNotFound();
        $this->assertDatabaseCount('worlds', 2);
    }

    // --- Verlassene Dörfer wachsen ---

    private function levels(Village $village): int
    {
        return array_sum($village->fresh()->levels());
    }

    public function test_abandoned_villages_grow_at_the_pace_of_their_world(): void
    {
        $slow = $this->village($this->slow, ['user_id' => null, 'grown_at' => now()]);
        $fast = $this->village($this->fast, ['user_id' => null, 'grown_at' => now()]);
        $player = $this->village($this->fast);
        $growth = app(AbandonedGrowth::class);
        $before = $this->levels($slow);

        Carbon::setTestNow(now()->addMinutes(71));
        $this->assertSame(0, $growth->run($this->fast));
        Carbon::setTestNow(now()->addMinute()); // 12 Std / 10
        $this->assertSame([0, 1], [$growth->run($this->slow), $growth->run($this->fast)]);
        $this->assertSame([$before, $before + 1, $before], [$this->levels($slow), $this->levels($fast), $this->levels($player)]);
        $this->assertGreaterThan(0, $fast->fresh()->points);
        $this->assertSame(0, $growth->run($this->fast));

        // Doppeltes Wachstum gilt sofort, 0 schaltet es ab.
        Carbon::setTestNow(now()->addMinutes(36));
        $this->fast->forceFill(['abandoned_speed' => 0])->save();
        $this->assertSame(0, $growth->run($this->fast));
        $this->fast->forceFill(['abandoned_speed' => 2])->save();
        $this->assertSame(1, $growth->run($this->fast));
    }

    public function test_growth_respects_limits_and_requirements(): void
    {
        config(['game.world.abandoned.growth.max' => ['headquarters' => 3, 'storage' => 2, 'wall' => 2, 'barracks' => 1, 'market' => 1]]);
        $village = $this->village($this->slow, ['user_id' => null]);
        for ($i = 0; $i < 30; $i++) {
            Carbon::setTestNow(now()->addHours(12));
            app(AbandonedGrowth::class)->run($this->slow);
            $levels = $village->fresh()->levels();
            $this->assertTrue($levels['wall'] === 0 || $levels['barracks'] >= 1);
            $this->assertTrue($levels['market'] === 0 || $levels['headquarters'] >= 3);
        }
        $this->assertSame([3, 2, 2, 1, 1, 1], [$levels['headquarters'], $levels['storage'], $levels['wall'], $levels['barracks'], $levels['market'], $levels['farm']]);
    }

    public function test_growth_never_overtakes_earlier_events(): void
    {
        $village = $this->village($this->slow, ['user_id' => null]);
        $before = $this->levels($village);
        GameEvent::schedule(EventType::BuildFinished, 1, now());

        $this->assertSame(0, app(AbandonedGrowth::class)->run($this->slow));
        $this->assertSame($before, $this->levels($village));
    }

    public function test_conquered_villages_stop_growing(): void
    {
        $village = $this->village($this->slow, ['user_id' => null]);
        app(AbandonedGrowth::class)->run($this->slow);
        $village->forceFill(['user_id' => User::factory()->create()->id])->save();
        $before = $this->levels($village);

        Carbon::setTestNow(now()->addYear());
        $this->assertSame(0, app(AbandonedGrowth::class)->run($this->slow));
        $this->assertSame($before, $this->levels($village));
    }

    public function test_worker_settles_every_world(): void
    {
        $this->artisan('game:work --once')->assertSuccessful();

        foreach ([$this->slow, $this->fast] as $world) {
            $this->assertSame(40, Village::where('world_id', $world->id)->count());
        }
    }
}
