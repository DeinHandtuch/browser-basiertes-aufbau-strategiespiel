<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailAndPasswordTest extends TestCase
{
    use RefreshDatabase;

    private function verificationUrl(User $user, string $email): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($email)]);
    }

    public function test_signed_link_verifies_email(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get($this->verificationUrl($user, $user->email))->assertRedirect('/');

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_manipulated_or_foreign_links_are_rejected(): void
    {
        $user = User::factory()->unverified()->create();
        $other = User::factory()->unverified()->create();
        $this->actingAs($user);

        $this->get($this->verificationUrl($user, $user->email).'x')->assertForbidden();
        $this->get($this->verificationUrl($user, 'andere@example.com'))->assertForbidden();
        $this->get($this->verificationUrl($other, $other->email))->assertForbidden();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $this->assertFalse($other->fresh()->hasVerifiedEmail());
    }

    public function test_reset_request_does_not_reveal_accounts(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->post('/passwort-vergessen', ['email' => 'unbekannt@example.com']);
        $unknown = session('status');
        $this->post('/passwort-vergessen', ['email' => $user->email]);

        $this->assertNotNull($unknown);
        $this->assertSame($unknown, session('status'));
        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_password_can_be_reset_once(): void
    {
        $user = User::factory()->create();
        $data = [
            'token' => Password::createToken($user),
            'email' => $user->email,
            'password' => 'neues-passwort-1',
            'password_confirmation' => 'neues-passwort-1',
        ];

        $this->get('/passwort-neu/'.$data['token'].'?email='.$user->email)->assertOk()->assertSee($user->email);
        $this->post('/passwort-neu', $data)->assertRedirect('/anmelden');
        $this->assertTrue(Hash::check('neues-passwort-1', $user->fresh()->password));

        $this->post('/passwort-neu', $data)->assertSessionHasErrors('email');
    }

    public function test_password_change_ends_other_sessions(): void
    {
        $user = User::factory()->create();
        $this->post('/anmelden', ['email' => $user->email, 'password' => 'password']);
        $this->get('/spiel')->assertOk();

        // Änderung auf einem anderen Gerät
        User::find($user->id)->update(['password' => 'neues-passwort-1']);
        $this->app['auth']->forgetGuards();

        $this->get('/spiel')->assertRedirect('/anmelden');
    }

    public function test_mails_are_fully_german(): void
    {
        $user = User::factory()->create();

        foreach ([new VerifyEmail, new ResetPassword('abc')] as $notification) {
            $html = (string) $notification->toMail($user)->render();

            $this->assertStringContainsString('Hallo!', $html);
            $this->assertStringContainsString('Falls der Knopf', $html);
            $this->assertDoesNotMatchRegularExpression('/\b(please|your|you|regards|rights)\b/i', strip_tags($html));
        }
    }
}
