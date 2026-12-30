<?php

namespace Tests\Feature;

use App\Enums\MovementType;
use App\Enums\TribeRole;
use App\Enums\UserRole;
use App\Game\Events\EventProcessor;
use App\Game\Garrison;
use App\Game\Movements;
use App\Game\Worlds;
use App\Models\ContentReport;
use App\Models\Conversation;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\GameEvent;
use App\Models\Message;
use App\Models\Tribe;
use App\Models\TribeMember;
use App\Models\User;
use App\Models\Village;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    private User $anna;

    private User $bert;

    protected function setUp(): void
    {
        parent::setUp();
        $this->anna = User::factory()->create(['name' => 'Anna']);
        $this->bert = User::factory()->create(['name' => 'Bert']);
    }

    private function message(): Message
    {
        $this->actingAs($this->anna)->post('/spiel/nachrichten', ['to' => 'Bert', 'subject' => 'Hallo', 'body' => 'Böser Text'])->assertSessionHasNoErrors();

        return Message::latest('id')->firstOrFail();
    }

    // --- Blockieren ---

    public function test_blocking_stops_messages_and_invitations(): void
    {
        $message = $this->message();
        $conversation = "/spiel/nachrichten/{$message->conversation_id}";

        $this->actingAs($this->bert)->post("/spiel/spieler/{$this->anna->id}/blockieren")->assertSessionHasNoErrors();
        $this->get($conversation)->assertOk()->assertDontSee('Böser Text');
        $this->get('/konto')->assertSee('Anna');

        $this->actingAs($this->anna)->post($conversation, ['body' => 'Noch was'])->assertSessionHasErrors('game');
        $this->post('/spiel/nachrichten', ['to' => 'Bert', 'subject' => 'x', 'body' => 'x'])->assertSessionHasErrors('to');
        $this->post('/spiel/stamm/gruenden', ['name' => 'Stamm', 'tag' => 'ST']);
        $this->post('/spiel/stamm/einladen', ['player' => 'Bert'])->assertSessionHasErrors('game');
        $this->assertDatabaseCount('messages', 1);

        $this->actingAs($this->bert)->post("/spiel/spieler/{$this->anna->id}/freigeben");
        $this->actingAs($this->anna)->post($conversation, ['body' => 'Noch was'])->assertSessionHasNoErrors();
        $this->post("/spiel/spieler/{$this->anna->id}/blockieren")->assertNotFound(); // sich selbst
    }

    public function test_group_conversations_continue_despite_a_block(): void
    {
        User::factory()->create(['name' => 'Cora']);
        $this->actingAs($this->anna)->post('/spiel/nachrichten', ['to' => 'Bert, Cora', 'subject' => 'Gruppe', 'body' => 'x']);
        $this->bert->blocked()->attach($this->anna->id);

        $this->post('/spiel/nachrichten/'.Conversation::sole()->id, ['body' => 'Weiter'])->assertSessionHasNoErrors();
    }

    // --- Melden ---

    public function test_reporting_keeps_a_copy_and_requires_access(): void
    {
        $message = $this->message();
        $url = "/spiel/melden/nachricht/{$message->id}";

        $this->actingAs($this->bert)->get($url)->assertOk()->assertSee('Böser Text');
        $this->post($url, ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post($url, ['reason' => 'Beleidigung'])->assertSessionHasNoErrors();
        $this->post($url, ['reason' => 'Noch einmal']);
        $report = ContentReport::sole();
        $this->assertSame(['Böser Text', 'Beleidigung', $this->anna->id], [$report->content, $report->reason, $report->reported_id]);

        // Fremde lesen über die Meldeseite nicht mit, eigene Texte meldet man nicht.
        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
        $this->actingAs($this->anna)->get($url)->assertNotFound();
        $this->get('/spiel/melden/quatsch/1')->assertNotFound();
    }

    public function test_staff_can_delete_reported_texts_for_everyone(): void
    {
        $message = $this->message();
        $cora = User::factory()->create(['name' => 'Cora']);
        $this->actingAs($this->bert)->post("/spiel/melden/nachricht/{$message->id}", ['reason' => 'Beleidigung']);
        ContentReport::forceCreate(['reporter_id' => $cora->id, 'reported_id' => $this->anna->id, 'type' => 'nachricht', 'reference_id' => $message->id, 'content' => 'Böser Text', 'reason' => 'Auch']);
        $url = '/verwaltung/meldungen/'.ContentReport::oldest('id')->first()->id.'/loeschen';
        $this->post($url)->assertNotFound();

        $moderator = User::factory()->create(['role' => UserRole::Moderator]);
        $this->actingAs($moderator)->withSession(['auth.password_confirmed_at' => time()]);

        // Gegen Gleichgestellte entscheidet jemand Höheres.
        $this->anna->forceFill(['role' => UserRole::Moderator])->save();
        $this->get('/verwaltung/meldungen')->assertOk()->assertDontSee('Nachricht löschen');
        $this->post($url)->assertSessionHasErrors('game');
        $this->assertSame('Böser Text', $message->fresh()->body);
        $this->anna->forceFill(['role' => UserRole::Player])->save();

        $this->get('/verwaltung/meldungen')->assertSee('Nachricht löschen');
        $this->post($url)->assertSessionHasNoErrors();
        $this->assertSame('', $message->fresh()->body);
        $this->assertSame(0, ContentReport::whereNull('handled_at')->count());
        $this->assertDatabaseHas('admin_actions', ['action' => 'remove', 'target_id' => $this->anna->id, 'user_id' => $moderator->id]);
        $this->post($url)->assertSessionHasErrors('game');

        // Der Beleg bleibt der Spielleitung, die Spieler sehen nur noch einen Hinweis.
        $this->get('/verwaltung/meldungen?erledigt=1')->assertSee('Böser Text')->assertSee('für alle gelöscht')->assertDontSee('Nachricht löschen');
        foreach ([$this->anna, $this->bert] as $user) {
            $this->actingAs($user->fresh())->get("/spiel/nachrichten/{$message->conversation_id}")->assertOk()
                ->assertSee('Von der Spielleitung gelöscht')->assertDontSee('Böser Text')->assertDontSee('Melden</a>', false);
            $this->get('/spiel/nachrichten')->assertOk()->assertSee('Hallo');
        }
        $this->get("/spiel/melden/nachricht/{$message->id}")->assertNotFound();
    }

    public function test_staff_can_delete_reported_forum_posts(): void
    {
        $this->actingAs($this->anna)->post('/spiel/stamm/gruenden', ['name' => 'Stamm', 'tag' => 'ST']);
        $this->post('/spiel/stamm/forum', ['title' => 'Thema', 'body' => 'Böser Beitrag']);
        $post = ForumPost::sole();
        $report = ContentReport::forceCreate(['reporter_id' => $this->bert->id, 'reported_id' => $this->anna->id, 'type' => 'beitrag', 'reference_id' => $post->id, 'content' => $post->body, 'reason' => 'x']);

        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))->withSession(['auth.password_confirmed_at' => time()]);
        $this->get('/verwaltung/meldungen')->assertSee('Forumsbeitrag löschen');
        $this->post("/verwaltung/meldungen/{$report->id}/loeschen")->assertSessionHasNoErrors();
        $this->actingAs($this->anna)->get("/spiel/stamm/forum/{$post->forum_thread_id}")->assertOk()->assertSee('Von der Spielleitung gelöscht')->assertDontSee('Böser Beitrag');
    }

    public function test_forum_posts_can_only_be_reported_by_members(): void
    {
        $this->actingAs($this->anna)->post('/spiel/stamm/gruenden', ['name' => 'Stamm', 'tag' => 'ST']);
        $this->post('/spiel/stamm/forum', ['title' => 'Geheim', 'body' => 'Interner Plan']);
        $url = '/spiel/melden/beitrag/'.ForumPost::sole()->id;

        $this->actingAs($this->bert)->get($url)->assertNotFound();
        TribeMember::forceCreate(['world_id' => app(Worlds::class)->id(), 'tribe_id' => Tribe::sole()->id, 'user_id' => $this->bert->id, 'role' => TribeRole::Member, 'joined_at' => now()]);
        $this->get($url)->assertOk()->assertSee('Interner Plan');
        $this->get("/spiel/melden/spieler/{$this->anna->id}")->assertOk();
    }

    // --- Konto löschen ---

    public function test_deleting_needs_the_password_and_leaves_no_personal_data(): void
    {
        $this->message();
        $this->actingAs($this->anna)->post('/spiel/stamm/gruenden', ['name' => 'Stamm', 'tag' => 'ST']);
        $this->post('/spiel/stamm/forum', ['title' => 'Thema', 'body' => 'x']);
        TribeMember::forceCreate(['world_id' => app(Worlds::class)->id(), 'tribe_id' => Tribe::sole()->id, 'user_id' => $this->bert->id, 'role' => TribeRole::Member, 'joined_at' => now()]);
        $first = Village::factory()->withBuildings()->create(['user_id' => $this->anna->id, 'name' => 'Dorf von Anna', 'x' => 1, 'y' => 1]);
        $second = Village::factory()->withBuildings()->create(['user_id' => $this->anna->id, 'name' => 'Annas Burg', 'x' => 2, 'y' => 2]);

        $this->post('/konto/loeschen', ['password' => 'falsch'])->assertSessionHasErrors('password');
        $this->assertModelExists($this->anna);

        $this->post('/konto/loeschen', ['password' => 'password'])->assertRedirect('/');
        $this->assertGuest();
        $this->assertModelMissing($this->anna);
        foreach ([$first, $second] as $village) {
            $this->assertSame([null, 'Verlassenes Dorf'], [$village->fresh()->user_id, $village->fresh()->name]);
        }
        $this->assertSame(TribeRole::Leader, $this->bert->membership()->sole()->role);
        $this->assertNull(ForumThread::sole()->user_id);

        // Was bleibt, funktioniert für die anderen weiter.
        $this->actingAs($this->bert->fresh());
        $this->get('/spiel/nachrichten/'.Conversation::sole()->id)->assertOk()->assertSee('Ehemaliger Spieler');
        $this->post('/spiel/nachrichten/'.Conversation::sole()->id, ['body' => 'Hallo?'])->assertSessionHasNoErrors();
        $this->get('/spiel/nachrichten')->assertOk();
        $this->get('/spiel/stamm/forum/'.ForumThread::sole()->id)->assertOk();
        $this->get("/spiel/karte/dorf/{$first->id}")->assertOk()->assertSee('Niemand');
    }

    public function test_troops_under_way_survive_the_deletion(): void
    {
        $home = Village::factory()->withBuildings()->create(['user_id' => $this->anna->id, 'x' => 1, 'y' => 1]);
        $target = Village::factory()->withBuildings()->create(['user_id' => $this->bert->id, 'x' => 2, 'y' => 1]);
        app(Movements::class)->start(MovementType::Attack, $home->id, $home->id, $target->id, ['axeman' => 5, 'governor' => 1], CarbonImmutable::now(), CarbonImmutable::now()->addMinute());

        $this->actingAs($this->anna)->post('/konto/loeschen', ['password' => 'password'])->assertRedirect('/');
        $this->travel(3)->hours();
        app(EventProcessor::class)->processDue(now());

        $this->assertSame(0, GameEvent::where('attempts', '>', 0)->count(), (string) GameEvent::max('error'));
        $this->assertSame($this->bert->id, $target->fresh()->user_id);
        $this->assertSame(['axeman' => 5, 'governor' => 1], app(Garrison::class)->at($home->id, $home->id));
    }

    public function test_staff_must_resign_before_deleting(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin)->post('/konto/loeschen', ['password' => 'password'])->assertSessionHasErrors('game');
        $this->assertModelExists($admin);
    }

    public function test_legal_pages_are_public(): void
    {
        $this->get('/impressum')->assertOk()->assertSee('Impressum');
        $this->get('/datenschutz')->assertOk()->assertSee('Datenschutz');
    }
}
