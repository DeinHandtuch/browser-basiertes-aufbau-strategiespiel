<?php

namespace Tests\Feature;

use App\Enums\TribeRole;
use App\Game\Worlds;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\Tribe;
use App\Models\TribeInvitation;
use App\Models\TribeMember;
use App\Models\User;
use App\Models\Village;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TribeTest extends TestCase
{
    use RefreshDatabase;

    private Tribe $tribe;

    private User $leader;

    private User $officer;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->leader = User::factory()->create(['name' => 'Anna']);
        $this->actingAs($this->leader)->post('/spiel/stamm/gruenden', ['name' => 'Nordwacht', 'tag' => 'NW', 'description' => 'Hallo'])->assertSessionHasNoErrors();
        $this->tribe = Tribe::sole();
        $this->officer = $this->join('Bert', TribeRole::Officer);
        $this->member = $this->join('Cora', TribeRole::Member);
    }

    private function join(string $name, TribeRole $role): User
    {
        $user = User::factory()->create(['name' => $name]);
        TribeMember::forceCreate(['world_id' => app(Worlds::class)->id(), 'tribe_id' => $this->tribe->id, 'user_id' => $user->id, 'role' => $role, 'joined_at' => now()]);

        return $user;
    }

    private function role(User $user): ?TribeRole
    {
        return $user->membership()->first()?->role;
    }

    public function test_founding(): void
    {
        $this->assertSame(TribeRole::Leader, $this->role($this->leader));

        // Zweiter Stamm, vergebenes Kürzel, unzulässige Namen
        $this->post('/spiel/stamm/gruenden', ['name' => 'Zweiter', 'tag' => 'ZW'])->assertSessionHasErrors('game');
        $this->actingAs(User::factory()->create());
        $this->post('/spiel/stamm/gruenden', ['name' => 'Anders', 'tag' => 'nw'])->assertSessionHasErrors('game');
        $this->post('/spiel/stamm/gruenden', ['name' => '<b>x</b>', 'tag' => 'XX'])->assertSessionHasErrors('name');
        $this->post('/spiel/stamm/gruenden', ['name' => 'Gut so', 'tag' => 'a-b'])->assertSessionHasErrors('tag');
        $this->assertDatabaseCount('tribes', 1);
    }

    public function test_invitation_and_joining(): void
    {
        $guest = User::factory()->create(['name' => 'Dora']);
        $this->actingAs($this->member)->post('/spiel/stamm/einladen', ['player' => 'Dora'])->assertForbidden();
        $this->actingAs($this->officer)->post('/spiel/stamm/einladen', ['player' => 'Dora'])->assertSessionHasNoErrors();
        $this->post('/spiel/stamm/einladen', ['player' => 'Dora'])->assertSessionHasErrors('game');
        $this->post('/spiel/stamm/einladen', ['player' => 'Gibtsnicht'])->assertSessionHasErrors('player');
        $invitation = TribeInvitation::sole();

        // Fremde können die Einladung nicht nutzen.
        $this->actingAs(User::factory()->create())->post("/spiel/stamm/einladung/{$invitation->id}/annehmen")->assertSessionHasErrors('game');

        $this->actingAs($guest)->get('/spiel/stamm')->assertOk()->assertSee('Nordwacht')->assertSee('Annehmen');
        $this->post("/spiel/stamm/einladung/{$invitation->id}/annehmen")->assertSessionHasNoErrors();
        $this->assertSame(TribeRole::Member, $this->role($guest));
        $this->assertDatabaseCount('tribe_invitations', 0);
    }

    public function test_full_tribe_keeps_the_invitation(): void
    {
        config(['game.social.tribe.max_members' => 3]);
        $guest = User::factory()->create();
        $invitation = TribeInvitation::forceCreate(['tribe_id' => $this->tribe->id, 'user_id' => $guest->id]);

        $this->actingAs($guest)->post("/spiel/stamm/einladung/{$invitation->id}/annehmen")->assertSessionHasErrors('game');
        $this->assertNull($this->role($guest));
        $this->assertDatabaseCount('tribe_invitations', 1);
    }

    public function test_roles_limit_what_members_may_do(): void
    {
        $url = fn (User $user, string $action): string => "/spiel/stamm/mitglied/{$user->id}/{$action}";

        $this->actingAs($this->member)->post($url($this->officer, 'entfernen'))->assertForbidden();
        $this->post($url($this->member, 'rolle'), ['role' => 'leader'])->assertForbidden();
        $this->post('/spiel/stamm/aufloesen', ['confirm' => 1])->assertForbidden();
        $this->post('/spiel/stamm/profil', ['name' => 'Meins', 'tag' => 'ME'])->assertForbidden();

        $this->actingAs($this->officer)->post($url($this->leader, 'entfernen'))->assertSessionHasErrors('game');
        $this->post($url($this->member, 'rolle'), ['role' => 'officer'])->assertForbidden();
        $this->post($url($this->member, 'entfernen'))->assertSessionHasNoErrors();
        $this->assertNull($this->role($this->member));

        // Mitglieder anderer Stämme sind unerreichbar.
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->post('/spiel/stamm/gruenden', ['name' => 'Südwacht', 'tag' => 'SW']);
        $this->actingAs($this->leader)->post($url($stranger, 'entfernen'))->assertSessionHasErrors('game');
        $this->assertSame(TribeRole::Leader, $this->role($stranger));
    }

    public function test_leadership_must_be_handed_over_before_leaving(): void
    {
        $this->actingAs($this->leader)->post('/spiel/stamm/verlassen')->assertSessionHasErrors('game');
        $this->post("/spiel/stamm/mitglied/{$this->leader->id}/rolle", ['role' => 'member'])->assertSessionHasErrors('game');

        $this->post("/spiel/stamm/mitglied/{$this->officer->id}/rolle", ['role' => 'leader'])->assertSessionHasNoErrors();
        $this->post('/spiel/stamm/verlassen')->assertSessionHasNoErrors();
        $this->assertNull($this->role($this->leader));

        $this->actingAs($this->member)->post('/spiel/stamm/verlassen');
        $this->actingAs($this->officer)->post('/spiel/stamm/verlassen');
        $this->assertDatabaseCount('tribes', 0);
    }

    public function test_dissolving_needs_confirmation(): void
    {
        $this->actingAs($this->leader)->post('/spiel/stamm/aufloesen')->assertSessionHasErrors('confirm');
        $this->post('/spiel/stamm/aufloesen', ['confirm' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('tribe_members', 0);
    }

    public function test_tribe_pages(): void
    {
        $this->actingAs($this->leader)->get('/spiel/stamm')->assertOk()->assertSee('Stamm auflösen')->assertSee('Rolle ändern');
        $this->actingAs($this->member)->get('/spiel/stamm')->assertOk()->assertDontSee('Stamm auflösen')->assertDontSee('Verwalten');
        $this->actingAs(User::factory()->create())->get("/spiel/stamm/{$this->tribe->id}")->assertOk()
            ->assertSee('Cora')->assertDontSee('Forum öffnen')->assertDontSee('Verlassen');
    }

    public function test_tribe_mates_are_marked_on_the_map(): void
    {
        Village::factory()->withBuildings()->create(['user_id' => $this->leader->id, 'x' => 100, 'y' => 100]);
        $mate = Village::factory()->withBuildings()->create(['user_id' => $this->member->id, 'x' => 101, 'y' => 100]);

        $this->actingAs($this->leader)->get('/spiel/karte')->assertOk()->assertSee('tile village ally');
        $home = $this->leader->villages()->sole();
        $this->get("/spiel/dorf/{$home->id}/senden/{$mate->id}")->assertOk()->assertSee('jemandem aus deinem Stamm');
    }

    // --- Forum ---

    private function thread(): ForumThread
    {
        $this->actingAs($this->member)->post('/spiel/stamm/forum', ['title' => 'Plan', 'body' => "Zeile 1\n<script>alert(1)</script>"])->assertSessionHasNoErrors();

        return ForumThread::latest('id')->firstOrFail();
    }

    public function test_forum_shows_text_safely_and_tracks_unread(): void
    {
        $thread = $this->thread();
        $this->assertSame(0, $this->member->tribeNews());
        $this->assertSame(1, $this->leader->tribeNews());

        $this->actingAs($this->leader)->get('/spiel/stamm/forum')->assertOk()->assertSee('neu');
        $this->get("/spiel/stamm/forum/{$thread->id}")->assertOk()
            ->assertDontSee('<script>alert', false)->assertSee('&lt;script&gt;alert(1)', false);
        $this->assertSame(0, $this->leader->tribeNews());

        $this->post("/spiel/stamm/forum/{$thread->id}", ['body' => 'Gut'])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->member->tribeNews());
    }

    public function test_forum_is_closed_to_outsiders(): void
    {
        $thread = $this->thread();
        $stranger = User::factory()->create();

        foreach ([$stranger, tap($stranger, fn () => $this->actingAs($stranger)->post('/spiel/stamm/gruenden', ['name' => 'Fremde', 'tag' => 'FR']))] as $user) {
            $this->actingAs($user);
            $this->get("/spiel/stamm/forum/{$thread->id}")->assertNotFound();
            $this->post("/spiel/stamm/forum/{$thread->id}", ['body' => 'x'])->assertNotFound();
            $this->post("/spiel/stamm/forum/{$thread->id}/loeschen")->assertNotFound();
        }
        $this->actingAs(User::factory()->create())->get('/spiel/stamm/forum')->assertNotFound();
        // Wer den Stamm verlässt, verliert den Zugang sofort.
        $this->actingAs($this->member)->post('/spiel/stamm/verlassen');
        $this->get("/spiel/stamm/forum/{$thread->id}")->assertNotFound();
    }

    public function test_forum_moderation(): void
    {
        $thread = $this->thread();
        $url = "/spiel/stamm/forum/{$thread->id}";
        $this->actingAs($this->leader)->post($url, ['body' => 'Antwort']);
        $answer = ForumPost::latest('id')->firstOrFail();

        $this->actingAs($this->member);
        foreach (['anpinnen', 'schliessen', 'loeschen', "beitrag/{$answer->id}/loeschen"] as $action) {
            $this->post("{$url}/{$action}")->assertForbidden();
        }

        $this->actingAs($this->officer)->post("{$url}/beitrag/{$answer->id}/loeschen")->assertRedirect();
        $this->post("{$url}/beitrag/".ForumPost::sole()->id.'/loeschen')->assertForbidden(); // trägt das Thema
        $this->post("{$url}/schliessen");
        $this->actingAs($this->member)->post($url, ['body' => 'Noch was'])->assertSessionHasErrors('game');
        $this->actingAs($this->officer)->post("{$url}/loeschen")->assertRedirect('/spiel/stamm/forum');
        $this->assertDatabaseCount('forum_posts', 0);
    }

    public function test_long_threads_open_at_the_end(): void
    {
        config(['game.social.per_page' => 2]);
        $thread = $this->thread();
        foreach (['Zweiter', 'Dritter'] as $body) {
            $this->post("/spiel/stamm/forum/{$thread->id}", ['body' => $body]);
        }

        $this->get("/spiel/stamm/forum/{$thread->id}")->assertSee('Dritter')->assertDontSee('Zweiter');
        $this->get("/spiel/stamm/forum/{$thread->id}?page=1")->assertSee('Zweiter');
    }
}
