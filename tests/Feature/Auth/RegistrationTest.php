<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, mixed> $changes */
    private function register(array $changes = []): TestResponse
    {
        return $this->post('/registrieren', array_merge([
            'name' => 'Björn der-Rote',
            'email' => 'Bjoern@Example.com',
            'password' => 'sehr-geheim-123',
            'password_confirmation' => 'sehr-geheim-123',
        ], $changes));
    }

    public function test_player_can_register(): void
    {
        Notification::fake();
        $this->freezeSecond();

        $this->register()->assertRedirect('/email-bestaetigen');

        $user = User::sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('bjoern@example.com', $user->email);
        $this->assertNotSame('sehr-geheim-123', $user->password);
        $this->assertNull($user->email_verified_at);
        // Der Schutz beginnt erst mit dem Dorf in einer Welt.
        $this->assertDatabaseCount('world_players', 0);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_client_cannot_set_role_or_protection(): void
    {
        Notification::fake();

        $this->register(['role' => 'admin', 'email_verified_at' => '2020-01-01']);

        $user = User::sole();
        $this->assertSame(UserRole::Player, $user->role);
        $this->assertNull($user->email_verified_at);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalidInput(): array
    {
        return [
            'Name fehlt' => [['name' => ''], 'name'],
            'Name zu kurz' => [['name' => 'ab'], 'name'],
            'Name zu lang' => [['name' => str_repeat('a', 21)], 'name'],
            'Name mit HTML' => [['name' => '<b>Bob</b>'], 'name'],
            'Name mit doppeltem Leerzeichen' => [['name' => 'Bob  Bau'], 'name'],
            'Name reserviert' => [['name' => 'ADMIN'], 'name'],
            'Name als Liste' => [['name' => ['x']], 'name'],
            'E-Mail ungültig' => [['email' => 'keine-adresse'], 'email'],
            'E-Mail als Liste' => [['email' => ['x']], 'email'],
            'Passwort zu kurz' => [['password' => 'kurz', 'password_confirmation' => 'kurz'], 'password'],
            'Passwort nicht bestätigt' => [['password_confirmation' => 'anders-anders'], 'password'],
        ];
    }

    /** @param array<string, mixed> $input */
    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_rejected(array $input, string $field): void
    {
        $this->register($input)->assertSessionHasErrors($field);
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_name_and_email_are_unique_regardless_of_case(): void
    {
        User::factory()->create(['name' => 'Gustav', 'email' => 'gustav@example.com']);

        $this->register(['name' => 'GUSTAV', 'email' => 'GUSTAV@example.com'])
            ->assertSessionHasErrors(['name', 'email']);
    }

    public function test_registrations_are_rate_limited(): void
    {
        config(['game.security.limits.registrations_per_hour' => 2]);

        $this->register(['name' => '']);
        $this->register(['name' => '']);
        $this->register(['name' => ''])->assertTooManyRequests()->assertSee('Zu viele Anfragen');
    }
}
