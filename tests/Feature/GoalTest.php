<?php

namespace Tests\Feature;

use App\Enums\Building;
use App\Enums\EventType;
use App\Enums\MovementType;
use App\Enums\Resource;
use App\Enums\TribeRole;
use App\Enums\UserRole;
use App\Enums\WorldGoal;
use App\Game\Events\EventProcessor;
use App\Game\Movements;
use App\Game\Victory\Goals;
use App\Game\VillageFounder;
use App\Game\WorldDeletion;
use App\Game\Worlds;
use App\Models\Announcement;
use App\Models\GameEvent;
use App\Models\Movement;
use App\Models\Tribe;
use App\Models\TribeMember;
use App\Models\User;
use App\Models\Victory;
use App\Models\Village;
use App\Models\World;
use App\Models\WorldPlayer;
use App\Moderation\AccountDeletion;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Siegziele: Herrschaft, Zeitrunde, Ende einer Welt. */
class GoalTest extends TestCase
{
    use RefreshDatabase;

    private World $world;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-05-01 12:00:00.000'));
        $this->world = World::sole();
    }

    /** @param array<string, mixed> $data */
    private function goal(WorldGoal $goal, array $data = []): void
    {
        app(Goals::class)->set($this->world->id, [
            'goal' => $goal, 'goal_starts_at' => now(),
            ...($goal->isDominance() ? ['goal_percent' => 50, 'goal_hold_hours' => 24, 'goal_min_villages' => 4] : ['goal_winner' => 'player', 'goal_ends_at' => now()->addDays(10)]),
            ...$data,
        ]);
        $this->world->refresh();
        app(Worlds::class)->forget();
    }

    /** @return list<Village> */
    private function villages(User $user, int $count, int $points = 100): array
    {
        WorldPlayer::insertOrIgnore(['world_id' => $this->world->id, 'user_id' => $user->id, 'joined_at' => now()]);

        return Village::factory($count)->withBuildings(['woodcutter' => 1, 'storage' => 1])->create(['user_id' => $user->id])
            ->each(fn (Village $v) => Village::whereKey($v->id)->update(['points' => $points]))->all();
    }

    private function tribe(string $tag, User ...$members): Tribe
    {
        $tribe = Tribe::forceCreate(['world_id' => $this->world->id, 'name' => "Stamm {$tag}", 'tag' => $tag, 'description' => null]);
        foreach ($members as $member) {
            TribeMember::forceCreate(['world_id' => $this->world->id, 'tribe_id' => $tribe->id, 'user_id' => $member->id, 'role' => TribeRole::Leader, 'joined_at' => now()]);
        }

        return $tribe;
    }

    private function work(): void
    {
        app(EventProcessor::class)->processDue(now());
        app(EventProcessor::class)->watchGoals();
        $this->world->refresh();
        app(Worlds::class)->forget();
    }

    public function test_a_player_wins_after_holding_long_enough(): void
    {
        [$a, $b] = [User::factory()->create(['name' => 'Gustav']), User::factory()->create(['name' => 'Berta'])];
        $this->goal(WorldGoal::Player, ['goal_percent' => 60]);
        $this->villages($a, 2);
        $this->work();
        $this->assertNull($this->world->leader_id); // erst zwei von vier nötigen Dörfern
        $mine = $this->villages($a, 1);
        $this->villages($b, 2);
        Village::factory(9)->create(['user_id' => null]);
        $this->work();
        $this->assertSame([$a->id, 60.0], [$this->world->leader_id, $this->world->leader_share]);
        $this->actingAs($b)->get('/spiel')->assertSee('Gustav')->assertSee('60,0 %')->assertSee('24:00:00');
        $this->get("/welten/{$this->world->id}")->assertOk()->assertSee('Alleinherrschaft')->assertSee('60 % aller Spielerdörfer')->assertSee('24 Stunden lang');

        // Unterbrochen: Die Zeit beginnt von vorn.
        $this->travel(23)->hours();
        $this->villages($b, 2);
        $this->work();
        $this->assertNull($this->world->leader_id);
        $this->travel(2)->hours();
        $this->work();
        $this->assertFalse($this->world->isFinished());
        $this->villages($a, 5);
        $this->work();
        $start = now()->toImmutable();
        $this->travel(24 * 60 * 60 - 1)->seconds();
        $this->work();
        $this->assertFalse($this->world->isFinished());

        // Lange Pause: Gewonnen ist zum richtigen Zeitpunkt, nicht erst beim Nachholen.
        $this->travel(3)->days();
        $this->work();
        $this->assertEquals($start->addDay(), $this->world->finished_at);
        $victory = Victory::sole();
        $this->assertSame([$a->id, 8], [$victory->user_id, $victory->villages]);
        $this->assertSame([$a->id], $victory->winners()->pluck('users.id')->all());
        $this->assertDatabaseMissing('game_events', ['status' => 'pending']);

        $this->actingAs($a)->get("/spiel/dorf/{$mine[0]->id}")->assertOk()->assertSee('Gewonnen hat Gustav');
        $this->get("/spiel/spieler/{$a->id}")->assertSee('Sieger von Welt 1');
        $this->get('/')->assertSee('Ruhmeshalle')->assertSee('/img/trophy.svg', false)->assertSee('Gustav');
        auth()->logout();
        $this->get('/')->assertDontSee('Gustav');
    }

    public function test_equal_strength_keeps_the_old_leader_but_makes_no_new_one(): void
    {
        [$a, $b] = User::factory(2)->create();
        $this->goal(WorldGoal::Player);
        $this->villages($a, 2);
        $this->villages($b, 2);
        $this->work();
        $this->assertNull($this->world->leader_id);
        $extra = $this->villages($b, 1)[0];
        $this->work();
        $this->assertSame($b->id, $this->world->leader_id);
        $since = $this->world->leader_since;
        $this->travel(1)->hours();
        $extra->forceFill(['user_id' => null])->save();
        $this->work();
        $this->assertSame($b->id, $this->world->leader_id);
        $this->assertEquals($since, $this->world->leader_since);
    }

    public function test_dominance_counts_only_from_the_agreed_day(): void
    {
        $a = User::factory()->create();
        $this->villages($a, 5);
        $this->goal(WorldGoal::Player, ['goal_starts_at' => now()->addDays(3)]);
        $this->work();
        $this->assertNull($this->world->leader_id);
        $this->travel(3)->days();
        $this->work();
        $this->assertEquals(now(), $this->world->leader_since);
    }

    public function test_a_conquest_ends_the_dominance_at_its_own_time(): void
    {
        [$a, $b] = User::factory(2)->create();
        $this->goal(WorldGoal::Player, ['goal_percent' => 60]);
        $target = $this->villages($a, 3)[0];
        [$from] = $this->villages($b, 2);
        $this->work();
        $this->assertSame($a->id, $this->world->leader_id);

        // Die Eroberung trifft eine Sekunde vor dem Sieg ein, der Worker kommt erst Tage später dazu.
        Village::whereKey($target->id)->update(['loyalty' => 1, 'loyalty_at' => now()->addDays(2)]);
        app(Movements::class)->start(MovementType::Attack, $from->id, $from->id, $target->id, ['axeman' => 500, 'governor' => 1], now()->toImmutable(), now()->toImmutable()->addSeconds(86_399));
        $this->travel(3)->days();
        app(EventProcessor::class)->processDue(now());
        $this->assertSame([], GameEvent::whereNotNull('error')->pluck('error')->all());
        $this->world->refresh();

        $this->assertSame($b->id, $target->fresh()->user_id);
        $this->assertFalse($this->world->isFinished() && Victory::where('user_id', $a->id)->exists());
        $this->assertSame($b->id, Victory::sole()->user_id);
        $this->assertEquals(CarbonImmutable::parse('2026-05-01 12:00:00')->addSeconds(86_399 + 86_400), $this->world->finished_at);
    }

    public function test_a_tribe_wins_without_its_latecomers(): void
    {
        [$a, $b, $late, $enemy] = User::factory(4)->create();
        $tribe = $this->tribe('ROT', $a, $b);
        $this->tribe('BLAU', $enemy);
        foreach ([$a, $b, $enemy] as $user) {
            $this->villages($user, 2);
        }
        $this->goal(WorldGoal::Tribe, ['goal_percent' => 60, 'goal_hold_hours' => 336]);
        $this->work();
        $this->assertSame($tribe->id, $this->world->leader_id);
        $this->actingAs($enemy)->get('/spiel')->assertSee('Stamm ROT')->assertSee('66,6 %');

        $this->travel(12)->days();
        TribeMember::forceCreate(['world_id' => $this->world->id, 'tribe_id' => $tribe->id, 'user_id' => $late->id, 'role' => TribeRole::Member, 'joined_at' => now()]);
        $this->travel(2)->days();
        $this->work();
        $this->assertTrue($this->world->isFinished());
        $this->assertEqualsCanonicalizing([$a->id, $b->id], Victory::sole()->winners()->pluck('users.id')->all());

        // Danach ändert sich auch an den Stämmen nichts mehr.
        $this->actingAs($a)->post('/spiel/stamm/verlassen', ['confirm' => 1])->assertSessionHasErrors();
        $this->assertSame(3, $tribe->members()->count());
        // Der Sieg überlebt das Löschen der Welt.
        World::forceCreate(['name' => 'Neu', 'speed' => 1, 'abandoned_speed' => 0, 'is_open' => true]);
        app(WorldDeletion::class)->delete($this->world->id);
        $this->assertSame(['Welt 1', 'Stamm ROT [ROT]'], [Victory::sole()->world_name, Victory::sole()->winnerName()]);
    }

    /** Ein Stamm zerfällt kurz vor dem Ende, ohne dass der Worker es vorher bemerkt. */
    public function test_the_last_check_happens_at_the_moment_of_victory(): void
    {
        [$a, $b, $enemy] = User::factory(3)->create();
        $tribe = $this->tribe('ROT', $a, $b);
        foreach ([$a, $b, $enemy] as $user) {
            $this->villages($user, 2);
        }
        $this->goal(WorldGoal::Tribe, ['goal_percent' => 60]);
        $this->work();
        $this->travel(24)->hours();
        $tribe->members()->where('user_id', $b->id)->delete();
        app(EventProcessor::class)->processDue(now());
        $this->assertFalse($this->world->refresh()->isFinished());
        $this->assertNull($this->world->leader_id);
        $this->assertDatabaseCount('victories', 0);
    }

    public function test_a_round_ends_on_time_and_the_best_player_wins(): void
    {
        [$a, $b, $c] = User::factory(3)->create();
        $this->goal(WorldGoal::Round);
        $this->villages($a, 1, 300);
        $this->villages($b, 3, 100); // gleich viele Punkte, mehr Dörfer
        $this->villages($c, 1, 299);
        $this->actingAs($c)->get('/spiel')->assertDontSee('Diese Welt endet');
        $this->travel(8)->days();
        $this->actingAs($c)->get('/spiel')->assertSee('Diese Welt endet am');
        $this->travel(2)->days();
        $this->work();
        $this->assertSame([$b->id, 300], [Victory::sole()->user_id, Victory::sole()->points]);
    }

    public function test_a_tribe_can_win_a_round_and_an_empty_one_has_no_winner(): void
    {
        [$a, $b] = User::factory(2)->create();
        $this->villages($a, 1, 900);
        $this->villages($b, 1, 100);
        $this->goal(WorldGoal::Round, ['goal_winner' => 'tribe']);
        $this->travel(10)->days();
        $this->work();
        $this->assertTrue($this->world->isFinished());
        $this->assertDatabaseCount('victories', 0);
        $this->actingAs($a)->get('/spiel')->assertSee('Es gibt keinen Sieger');
    }

    public function test_a_finished_world_stands_still(): void
    {
        [$a, $b] = User::factory(2)->create();
        [$mine] = $this->villages($a, 1);
        [$other] = $this->villages($b, 1);
        Village::whereKey($mine->id)->update(['wood' => 500_000, 'clay' => 500_000, 'iron' => 500_000, 'loyalty' => 50]);
        $this->goal(WorldGoal::Round, ['goal_ends_at' => now()->addMinutes(10)]);
        $this->actingAs($a)->post("/spiel/dorf/{$mine->id}/bauen", ['building' => 'clay_pit', 'level' => $mine->level(Building::ClayPit) + 1])->assertSessionHasNoErrors();
        app(Movements::class)->start(MovementType::Attack, $other->id, $other->id, $mine->id, ['axeman' => 5], now()->toImmutable(), now()->toImmutable()->addHours(2));
        $this->travel(10)->minutes();
        $this->work();
        $wood = $mine->fresh()->stockAt(Resource::Wood, now());

        $this->travel(5)->days();
        $this->work();
        $this->assertSame($wood, $mine->fresh()->stockAt(Resource::Wood, now()));
        $this->assertSame(50, $mine->fresh()->loyaltyAt(now()));
        $this->assertSame($mine->level(Building::ClayPit), $mine->fresh()->level(Building::ClayPit));
        $this->assertSame('cancelled', Movement::sole()->status->value);
        foreach (['/spiel', "/spiel/dorf/{$mine->id}/truppen", "/spiel/dorf/{$mine->id}/markt", '/spiel/karte', '/spiel/rangliste', "/spiel/dorf/{$mine->id}/gebaeude/headquarters", "/spiel/dorf/{$mine->id}/senden/{$other->id}", "/welten/{$this->world->id}", '/'] as $page) {
            $this->get($page)->assertOk();
        }
        $this->post("/spiel/dorf/{$mine->id}/bauen", ['building' => 'woodcutter', 'level' => 2])->assertSessionHasErrors('game');
        $this->post("/spiel/dorf/{$mine->id}/umbenennen", ['name' => 'Neuer Name'])->assertSessionHasErrors('game');

        $this->assertSame(0, app(VillageFounder::class)->replenishAbandoned());

        // Niemand kommt mehr dazu, und wer kein Dorf hat, landet nicht in einer Schleife.
        $new = User::factory()->create();
        $this->actingAs($new)->post("/welten/{$this->world->id}")->assertSessionHasErrors('game');
        $this->assertSame(0, $new->allVillages()->count());
        Village::whereKey($other->id)->update(['user_id' => null]);
        $this->actingAs($b)->get('/spiel')->assertRedirect("/welten/{$this->world->id}");
        $this->get("/welten/{$this->world->id}")->assertOk()->assertSee('nimmt niemanden mehr auf');

        // Ein Konto lässt sich trotzdem löschen, der Name verschwindet.
        app(AccountDeletion::class)->delete($a);
        $this->assertSame('Gelöschter Spieler', Victory::sole()->winnerName());
        $this->assertDatabaseCount('victory_user', 0);
    }

    public function test_admin_must_choose_a_goal_for_a_new_world(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))->withSession(['auth.password_confirmed_at' => time()]);
        $base = ['speed' => '100', 'abandoned_speed' => '0', 'is_open' => '1'];
        $tribe = ['goal' => 'tribe', 'tribe_percent' => '60', 'tribe_hold' => '14', 'tribe_min_days' => '30', 'tribe_min_villages' => '50'];
        $this->get('/verwaltung/welten')->assertOk()->assertSee('Bitte wählen');
        foreach ([[], ['goal' => 'x'], ['goal' => ['tribe']], ['goal' => 'tribe'], [...$tribe, 'tribe_percent' => '0'], [...$tribe, 'tribe_percent' => '101'], [...$tribe, 'tribe_hold' => '0'], [...$tribe, 'tribe_min_days' => '-1'],
            ['goal' => 'round', 'round_days' => '5'], ['goal' => 'round', 'round_days' => '5', 'round_winner' => 'admin'], ['goal' => 'round', 'round_days' => ['5'], 'round_winner' => 'tribe']] as $bad) {
            $this->post('/verwaltung/welten', [...$base, 'name' => 'Falsch', ...$bad])->assertSessionHasErrors();
        }
        $this->assertDatabaseCount('worlds', 1);

        $this->post('/verwaltung/welten', [...$base, 'name' => 'Stammeswelt', ...$tribe])->assertSessionHasNoErrors();
        $world = World::firstWhere('name', 'Stammeswelt');
        $this->assertSame([WorldGoal::Tribe, 60, 336.0, 50], [$world->goal, $world->goal_percent, $world->goal_hold_hours, $world->goal_min_villages]);
        $this->assertEquals(now()->addDays(30), $world->goal_starts_at);

        $this->post('/verwaltung/welten', [...$base, 'name' => 'Runde', 'goal' => 'round', 'round_days' => '60', 'round_winner' => 'tribe', 'tribe_percent' => 'egal'])->assertSessionHasNoErrors();
        $round = World::firstWhere('name', 'Runde');
        $this->assertTrue($round->tribeWins());
        $this->assertEquals(now()->addDays(60), GameEvent::where('type', EventType::WorldEnded)->where('reference_id', $round->id)->sole()->due_at);
        $this->get('/verwaltung/welten')->assertOk()->assertSee('14 Tage lang')->assertSee('Der Stamm');

        app(WorldDeletion::class)->delete($round->id);
        $this->assertDatabaseMissing('game_events', ['type' => 'world_ended']);
    }

    public function test_a_running_world_gets_a_goal_only_once(): void
    {
        $url = "/verwaltung/welten/{$this->world->id}/ziel";
        $round = ['goal' => 'round', 'round_days' => '5', 'round_winner' => 'player'];
        $this->actingAs(User::factory()->create(['role' => UserRole::Moderator]))->withSession(['auth.password_confirmed_at' => time()])->post($url, $round)->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))->withSession(['auth.password_confirmed_at' => time()]);
        $this->post($url, ['goal' => 'none'])->assertSessionHasErrors('goal');
        $this->post($url, $round)->assertSessionHasNoErrors();
        $this->assertSame("{$this->world->name} hat jetzt ein Siegziel", Announcement::sole()->subject);
        $this->post($url, [...$round, 'round_days' => '1'])->assertSessionHasErrors('game');
        $this->assertEquals(now()->addDays(5), $this->world->fresh()->goal_ends_at);

        $this->travel(5)->days();
        $this->work();
        $this->get('/verwaltung/welten')->assertOk()->assertSee('entschieden');
        $this->post("/verwaltung/welten/{$this->world->id}", ['name' => 'Anders', 'speed' => '5', 'troop_speed' => '1', 'loyalty_per_hour' => '1', 'protection_hours' => '1', 'abandoned_speed' => '1', 'abandoned_per_player' => '1', 'is_open' => '1'])->assertSessionHasErrors('game');
        $this->artisan('game:work --once')->assertSuccessful();
    }
}
