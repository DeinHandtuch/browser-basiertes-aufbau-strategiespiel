<?php

namespace Tests\Feature;

use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Enums\FlagStatus;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Game\Events\EventProcessor;
use App\Models\AdminAction;
use App\Models\ContentReport;
use App\Models\GameEvent;
use App\Models\MultiAccountFlag;
use App\Models\PlayerLogin;
use App\Models\TradeTransport;
use App\Models\User;
use App\Models\Village;
use App\Models\World;
use App\Moderation\LoginTracker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $moderator;

    private User $player;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['name' => 'Chefin', 'role' => UserRole::Admin]);
        $this->moderator = User::factory()->create(['name' => 'Helfer', 'role' => UserRole::Moderator]);
        $this->player = User::factory()->create(['name' => 'Spieler', 'email' => 'geheim@example.com']);
    }

    /** Anmelden mit bereits bestätigtem Passwort. */
    private function as(User $user): static
    {
        return $this->actingAs($user->fresh())->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_area_is_hidden_from_players_and_asks_staff_for_the_password(): void
    {
        foreach (['', '/spieler', '/meldungen', '/mehrfachkonten', '/protokoll', "/spieler/{$this->player->id}"] as $path) {
            $this->as($this->player)->get("/verwaltung{$path}")->assertNotFound();
        }
        $this->post("/verwaltung/spieler/{$this->admin->id}/sperren", ['days' => 0, 'reason' => 'x'])->assertNotFound();
        $this->get('/spiel')->assertDontSee('Verwaltung');

        $this->flushSession();
        $this->actingAs($this->moderator)->get('/verwaltung')->assertRedirect('/passwort-bestaetigen');
        $this->post('/passwort-bestaetigen', ['password' => 'falsch'])->assertSessionHasErrors('password');
        $this->post('/passwort-bestaetigen', ['password' => 'password'])->assertRedirect('/verwaltung');
        $this->get('/verwaltung')->assertOk()->assertSee('Offene Meldungen');
    }

    public function test_pages_open(): void
    {
        foreach (['', '/spieler', '/meldungen', '/mehrfachkonten', '/protokoll', '/meldungen?erledigt=1', '/mehrfachkonten?erledigt=1', '/spieler?suche[]=x'] as $path) {
            $this->as($this->moderator)->get("/verwaltung{$path}")->assertOk();
        }
    }

    public function test_only_admins_see_email_addresses(): void
    {
        $url = "/verwaltung/spieler/{$this->player->id}";
        $this->as($this->moderator)->get($url)->assertOk()->assertDontSee('geheim@example.com');
        $this->get('/verwaltung/spieler?suche=geheim')->assertSee('Niemand gefunden');

        $this->as($this->admin)->get($url)->assertSee('geheim@example.com');
        $this->get('/verwaltung/spieler?suche=geheim')->assertSee('Spieler</a>', false);
    }

    public function test_ban_throws_out_shows_reason_and_can_be_lifted(): void
    {
        $url = "/verwaltung/spieler/{$this->player->id}";
        $this->as($this->moderator)->post("{$url}/sperren", ['days' => 3, 'reason' => 'Beleidigung'])->assertSessionHasNoErrors();
        $this->assertTrue($this->player->fresh()->isBanned());

        $this->actingAs($this->player->fresh())->get('/spiel')->assertRedirect('/anmelden');
        $this->assertStringContainsString('Grund: Beleidigung', (string) json_encode(session('errors')));
        $this->assertGuest();

        $this->as($this->moderator)->post("{$url}/entsperren")->assertSessionHasNoErrors();
        $this->assertFalse($this->player->fresh()->isBanned());
        $this->assertSame(['ban', 'unban'], AdminAction::orderBy('id')->pluck('action')->all());

        $this->post("{$url}/sperren", ['days' => 0, 'reason' => 'x']);
        $this->travel(5)->years();
        $this->assertTrue($this->player->fresh()->isBanned());
        $this->travelBack();
        $this->post("{$url}/sperren", ['days' => 2, 'reason' => 'x'])->assertSessionHasErrors('days');
    }

    public function test_nobody_acts_against_equals_or_superiors(): void
    {
        $other = User::factory()->create(['role' => UserRole::Moderator]);
        foreach ([$this->admin, $other, $this->moderator] as $target) {
            $this->as($this->moderator)->post("/verwaltung/spieler/{$target->id}/sperren", ['days' => 1, 'reason' => 'x'])->assertSessionHasErrors('game');
            $this->post("/verwaltung/spieler/{$target->id}/umbenennen", ['name' => 'Anders'])->assertSessionHasErrors('game');
            $this->assertFalse($target->fresh()->isBanned());
        }
        $this->post("/verwaltung/spieler/{$this->moderator->id}/rolle", ['role' => 'admin'])->assertNotFound();
        $this->assertSame(UserRole::Moderator, $this->moderator->fresh()->role);
    }

    public function test_roles_and_the_last_admin(): void
    {
        $this->as($this->admin)->post("/verwaltung/spieler/{$this->player->id}/rolle", ['role' => 'moderator'])->assertSessionHasNoErrors();
        $this->assertSame(UserRole::Moderator, $this->player->fresh()->role);
        $this->post("/verwaltung/spieler/{$this->admin->id}/rolle", ['role' => 'player'])->assertSessionHasErrors('game');

        $this->artisan('game:role', ['name' => 'Helfer', 'role' => 'admin'])->assertSuccessful();
        $this->artisan('game:role', ['name' => 'Helfer', 'role' => 'gott'])->assertFailed();
        $this->artisan('game:role', ['name' => 'Fehlt', 'role' => 'admin'])->assertFailed();
        $this->post("/verwaltung/spieler/{$this->admin->id}/rolle", ['role' => 'player'])->assertSessionHasNoErrors();
        $this->as($this->admin)->get('/verwaltung')->assertNotFound();
    }

    public function test_renaming_follows_the_registration_rules(): void
    {
        $url = "/verwaltung/spieler/{$this->player->id}/umbenennen";
        foreach (['admin', 'x', '<b>', 'Helfer'] as $name) {
            $this->as($this->moderator)->post($url, ['name' => $name])->assertSessionHasErrors('name');
        }
        $this->post($url, ['name' => 'Neuer Name'])->assertSessionHasNoErrors();
        $this->assertSame('Neuer Name', $this->player->fresh()->name);
    }

    public function test_cases_are_handled_but_not_ones_own(): void
    {
        $report = fn (User $reported) => ContentReport::forceCreate(['reporter_id' => $this->admin->id, 'reported_id' => $reported->id, 'type' => 'spieler', 'reference_id' => $reported->id, 'reason' => 'Grund X']);
        $other = $report($this->player);
        $own = $report($this->moderator);

        $this->as($this->moderator)->get('/verwaltung/meldungen')->assertSee('Grund X');
        $this->post("/verwaltung/meldungen/{$own->id}/erledigt")->assertSessionHasErrors('game');
        $this->post("/verwaltung/meldungen/{$other->id}/erledigt")->assertSessionHasNoErrors();
        $this->assertNull($own->fresh()->handled_at);
        $this->assertNotNull($other->fresh()->handled_at);

        $flag = MultiAccountFlag::forceCreate(['user_a_id' => $this->admin->id, 'user_b_id' => $this->player->id, 'score' => 50, 'evidence' => ['days' => 1, 'browser_days' => 1, 'from_a' => 0, 'from_b' => 0]]);
        $this->get('/verwaltung/mehrfachkonten')->assertSee('50 Punkte');
        $this->post("/verwaltung/mehrfachkonten/{$flag->id}", ['status' => 'harmless'])->assertSessionHasNoErrors();
        $this->assertSame(FlagStatus::Harmless, $flag->fresh()->status);
        $this->as($this->admin)->post("/verwaltung/mehrfachkonten/{$flag->id}", ['status' => 'open'])->assertSessionHasErrors('game');
    }

    public function test_failed_events_can_be_retried(): void
    {
        $village = Village::factory()->withBuildings()->create();
        $transport = TradeTransport::forceCreate(['origin_village_id' => $village->id, 'target_village_id' => $village->id, 'wood' => 100, 'merchants' => 1,
            'departs_at' => now(), 'arrives_at' => now(), 'returns_at' => now(), 'status' => OrderStatus::Active]);
        $event = GameEvent::forceCreate(['type' => EventType::TradeArrived, 'reference_id' => $transport->id, 'due_at' => now()->subHour(), 'status' => EventStatus::Failed, 'attempts' => 5, 'error' => 'Kaputt']);

        $this->as($this->moderator)->get('/verwaltung')->assertSee('Kaputt')->assertDontSee('Wiederholen');
        $this->post("/verwaltung/ereignis/{$event->id}/wiederholen")->assertNotFound();
        $this->as($this->admin)->post("/verwaltung/ereignis/{$event->id}/wiederholen")->assertSessionHasNoErrors();

        $this->travel(4)->seconds();
        app(EventProcessor::class)->processDue(now());
        $this->assertSame(EventStatus::Done, $event->fresh()->status);
        $this->assertGreaterThanOrEqual(100_000, $village->fresh()->wood);
    }

    public function test_only_admins_can_found_a_complete_test_village(): void
    {
        foreach ([$this->player, $this->moderator] as $user) {
            $this->as($user)->get('/spiel/doerfer')->assertOk()->assertDontSee('Testdorf anlegen');
            $this->post('/spiel/testdorf')->assertNotFound();
            $this->assertSame(1, $user->villages()->count());
        }

        $this->as($this->admin)->get('/spiel/doerfer')->assertSee('Testdorf anlegen');
        $this->post('/spiel/testdorf')->assertSessionHasNoErrors();

        $village = $this->admin->villages()->latest('id')->firstOrFail();
        $this->assertSame(2, $this->admin->villages()->count());
        $this->assertSame(array_map(fn (array $building): int => $building['max'], config('game.buildings')), array_intersect_key($village->levels(), config('game.buildings')));
        $this->assertSame(config('game.construction.max_points'), $village->points);
        $this->assertSame(400_000_000, $village->wood);
        $this->get("/spiel/dorf/{$village->id}")->assertOk()->assertSee("/spiel/dorf/{$village->id}/gebaeude/farm\"", false)->assertSee('Testdorf');
        $this->assertSame('test', AdminAction::sole()->action);

        World::whereKey($village->world_id)->update(['finished_at' => now()]);
        $this->from('/spiel/doerfer')->post('/spiel/testdorf')->assertSessionHasErrors('game');
        $this->assertSame(2, $this->admin->villages()->count());
    }

    public function test_admins_delete_reports_even_against_themselves(): void
    {
        $report = fn (User $against, User $by, bool $done = false): int => ContentReport::forceCreate([
            'type' => 'spieler', 'reference_id' => $against->id, 'reporter_id' => $by->id, 'reported_id' => $against->id,
            'reason' => 'Test', 'handled_at' => $done ? now() : null,
        ])->id;
        $mine = $report($this->admin, $this->player);
        $other = $report($this->player, $this->admin);
        $done = $report($this->player, $this->moderator, true);
        $left = fn (): array => ContentReport::orderBy('id')->pluck('id')->all();

        // Moderatoren dürfen es nicht und sehen auch keine Kästchen.
        $this->as($this->moderator)->get('/verwaltung/meldungen')->assertOk()->assertDontSee('ids[]', false);
        $this->post('/verwaltung/meldungen/loeschen', ['ids' => [$mine]])->assertNotFound();

        $this->as($this->admin)->get('/verwaltung/meldungen')->assertSee('ids[]', false);
        $this->post('/verwaltung/meldungen/loeschen')->assertSessionHasErrors('ids');
        $this->post('/verwaltung/meldungen/loeschen', ['ids' => [$mine]])->assertSessionHas('status', 'Die Meldung ist gelöscht.');
        $this->assertSame([$other, $done], $left());

        // "Alle" meint nur die angezeigte Liste und nichts, was danach dazukam.
        $new = $report($this->player, $this->player);
        $this->post('/verwaltung/meldungen/loeschen', ['until' => $done]);
        $this->assertSame([$done, $new], $left());
        $this->post('/verwaltung/meldungen/loeschen', ['until' => $new, 'erledigt' => 1])->assertRedirect('/verwaltung/meldungen?erledigt=1');
        $this->assertSame([$new], $left());
    }

    public function test_admins_delete_log_entries_and_accesses(): void
    {
        foreach (range(1, 3) as $i) {
            AdminAction::log($this->admin, 'test', null, "Eintrag {$i}");
        }
        $ids = AdminAction::orderBy('id')->pluck('id')->all();
        $this->as($this->moderator)->get('/verwaltung/protokoll')->assertSee('Eintrag 1')->assertDontSee('ids[]', false);
        $this->post('/verwaltung/protokoll/loeschen', ['ids' => $ids])->assertNotFound();
        $this->post('/verwaltung/zugriffe/loeschen', ['until' => 99])->assertNotFound();

        $this->as($this->admin)->get('/verwaltung/protokoll')->assertSee('ids[]', false);
        $this->post('/verwaltung/protokoll/loeschen', ['ids' => [$ids[0], $ids[2]]])->assertSessionHas('status', '2 Einträge sind gelöscht.');
        $this->assertSame([$ids[1]], AdminAction::pluck('id')->all());
        $this->post('/verwaltung/protokoll/loeschen', ['until' => $ids[1]]);
        $this->assertDatabaseCount('admin_actions', 0);

        PlayerLogin::query()->delete();
        foreach ([[$this->player, '203.0.113.7'], [$this->player, '203.0.113.8'], [$this->moderator, '198.51.100.1']] as [$user, $ip]) {
            app(LoginTracker::class)->record($user, Request::create('/', server: ['REMOTE_ADDR' => $ip]));
        }
        $newest = PlayerLogin::max('id');
        $this->get('/verwaltung/zugriffe')->assertSee('203.0.113.7')->assertSee('ids[]', false);
        $this->post('/verwaltung/zugriffe/loeschen', ['ids' => [PlayerLogin::where('ip', '203.0.113.7')->value('id')]]);
        $this->assertSame(['198.51.100.1', '203.0.113.8'], PlayerLogin::whereIn('ip', ['198.51.100.1', '203.0.113.7', '203.0.113.8'])->orderBy('ip')->pluck('ip')->all());
        // Mit einer Suche nur deren Treffer
        $this->post('/verwaltung/zugriffe/loeschen', ['until' => $newest, 'suche' => 'Spieler'])->assertRedirect('/verwaltung/zugriffe?suche=Spieler');
        $this->assertDatabaseHas('player_logins', ['ip' => '198.51.100.1']);
        $this->assertDatabaseMissing('player_logins', ['ip' => '203.0.113.8']);
    }
}
