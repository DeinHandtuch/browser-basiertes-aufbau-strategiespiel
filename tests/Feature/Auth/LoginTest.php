<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_player_can_log_in_and_out(): void
    {
        $user = User::factory()->create(['email' => 'spieler@example.com']);

        $this->post('/anmelden', ['email' => 'Spieler@Example.com', 'password' => 'password'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->get('/spiel')->assertOk()->assertSee($user->name);

        $this->post('/abmelden')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_same_message_for_wrong_password_and_unknown_email(): void
    {
        $user = User::factory()->create();

        foreach ([$user->email, 'unbekannt@example.com'] as $email) {
            $this->post('/anmelden', ['email' => $email, 'password' => 'falsch'])
                ->assertSessionHasErrors(['email' => 'E-Mail-Adresse oder Passwort ist falsch.']);
        }
        $this->assertGuest();
    }

    public function test_login_is_blocked_after_five_failures_and_reopens(): void
    {
        $user = User::factory()->create();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/anmelden', ['email' => $user->email, 'password' => 'falsch']);
        }

        $this->post('/anmelden', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->post('/anmelden', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/');
    }

    public function test_game_requires_login_and_verified_email(): void
    {
        $this->get('/spiel')->assertRedirect('/anmelden');

        $this->actingAs(User::factory()->unverified()->create())
            ->get('/spiel')->assertRedirect('/email-bestaetigen');
    }

    public function test_banned_player_is_logged_out(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['banned_until' => now()->addDay()])->save();

        $this->actingAs($user)->get('/spiel')->assertRedirect('/anmelden')->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_expired_ban_no_longer_applies(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['banned_until' => now()->subSecond()])->save();

        $this->actingAs($user)->get('/spiel')->assertOk();
    }

    public function test_activity_is_recorded(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/spiel');

        $this->assertNotNull($user->fresh()->last_active_at);
    }
}
