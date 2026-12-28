<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Announcement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnnouncementTest extends TestCase
{
    use RefreshDatabase;

    private function as(UserRole $role): static
    {
        return $this->actingAs(User::factory()->create(['role' => $role]))->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_every_player_sees_an_announcement_until_dismissed(): void
    {
        $player = User::factory()->create();
        $this->as(UserRole::Admin)->post('/verwaltung/rundmeldungen', ['subject' => 'Wartung', 'body' => "Heute <b>Abend</b>\num acht."])->assertSessionHasNoErrors();
        $this->post('/verwaltung/rundmeldungen', ['subject' => 'Zweite', 'body' => 'Noch etwas.'])->assertSessionHasNoErrors();
        [$first, $second] = Announcement::oldest('id')->get();

        // Auf jeder Seite, eine nach der anderen, und ohne HTML auszuführen.
        $this->actingAs($player);
        foreach (['/', '/spiel', '/spiel/karte'] as $page) {
            $this->get($page)->assertOk()->assertSee('Wartung')->assertSee('Heute <b>Abend</b>')->assertDontSee('Zweite');
        }
        $this->post("/rundmeldungen/{$first->id}/gelesen")->assertRedirect();
        $this->actingAs($player->fresh())->get('/spiel')->assertDontSee('Wartung')->assertSee('Zweite');
        $this->post("/rundmeldungen/{$second->id}/gelesen");
        $this->post("/rundmeldungen/{$first->id}/gelesen"); // alter Tab
        $this->actingAs($player->fresh());
        $this->get('/spiel')->assertDontSee('Wartung')->assertDontSee('Zweite');
        $this->get('/rundmeldungen')->assertOk()->assertSee('Wartung')->assertSee('Zweite');
        $this->post('/rundmeldungen/999/gelesen')->assertNotFound();
    }

    public function test_new_players_do_not_get_old_announcements(): void
    {
        Announcement::forceCreate(['subject' => 'Alt', 'body' => 'x', 'created_at' => now()->subDay()]);

        $this->actingAs(User::factory()->create())->get('/spiel')->assertDontSee('Rundmeldung der Spielleitung');
    }

    public function test_only_admins_write_and_withdraw(): void
    {
        $announcement = Announcement::forceCreate(['subject' => 'Alt', 'body' => 'x']);
        foreach ([UserRole::Player, UserRole::Moderator] as $role) {
            $this->as($role)->get('/verwaltung/rundmeldungen')->assertNotFound();
            $this->post('/verwaltung/rundmeldungen', ['subject' => 'a', 'body' => 'b'])->assertNotFound();
            $this->post("/verwaltung/rundmeldungen/{$announcement->id}/loeschen")->assertNotFound();
        }
        $this->as(UserRole::Admin);
        foreach ([['body' => 'b'], ['subject' => 'a'], ['subject' => str_repeat('a', 81), 'body' => 'b'], ['subject' => ['a'], 'body' => 'b']] as $bad) {
            $this->post('/verwaltung/rundmeldungen', $bad)->assertSessionHasErrors();
        }
        $this->assertDatabaseCount('announcements', 1);
        $this->get('/verwaltung/rundmeldungen')->assertOk()->assertSee('Zurückziehen');
        $this->post("/verwaltung/rundmeldungen/{$announcement->id}/loeschen")->assertSessionHasNoErrors();
        $this->assertDatabaseCount('announcements', 0);
        $this->assertDatabaseCount('admin_actions', 1);
    }

    public function test_players_can_be_banned_from_the_list(): void
    {
        $free = User::factory()->create(['name' => 'Freigeist']);
        $banned = User::factory()->create(['name' => 'Raufbold', 'banned_until' => now()->addDay()]);
        $this->as(UserRole::Admin);

        $this->get('/verwaltung/spieler')->assertSee('Freigeist sperren')->assertSee('Raufbold entsperren')->assertSee("/verwaltung/spieler/{$free->id}#sperren", false);
        $this->get('/verwaltung/spieler?gesperrt=1')->assertSee('Raufbold')->assertDontSee('Freigeist');
        $this->get("/verwaltung/spieler/{$banned->id}")->assertSee('id="sperren"', false);
    }

    public function test_theme_choice_is_remembered(): void
    {
        $this->get('/')->assertSee('media="(prefers-color-scheme: dark)"', false);
        $this->from('/')->post('/ansicht', ['theme' => 'dark'])->assertRedirect('/')->assertPlainCookie('theme', 'dark');
        $this->post('/ansicht', ['theme' => 'lila'])->assertSessionHasErrors('theme');

        $this->withUnencryptedCookie('theme', 'dark')->get('/')->assertSee('/css/dark.css', false)->assertDontSee('prefers-color-scheme', false);
        $this->withUnencryptedCookie('theme', 'dark')->get('/gibt-es-nicht')->assertNotFound()->assertSee('/css/dark.css', false);
        $this->withUnencryptedCookie('theme', 'light')->get('/')->assertDontSee('/css/dark.css', false);
        $this->withUnencryptedCookie('theme', '"><script>')->get('/')->assertDontSee('"><script>', false);
    }
}
