<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_tests_never_touch_the_game_database(): void
    {
        $this->assertSame('aufbauspiel_test', DB::selectOne('select database() as name')->name);
    }

    public function test_pages_send_security_headers(): void
    {
        $response = $this->get('/')->assertOk()->assertHeader('X-Frame-Options', 'DENY');

        $this->assertStringContainsString("default-src 'self'", $response->headers->get('Content-Security-Policy'));
    }

    public function test_player_names_are_escaped(): void
    {
        $user = User::factory()->create(['name' => '<script>x</script>']);

        $this->actingAs($user)->get('/spiel')
            ->assertSee('&lt;script&gt;', false)
            ->assertDontSee('<script>', false);
    }

    public function test_requests_are_rate_limited_per_player(): void
    {
        config(['game.security.limits.requests_per_minute' => 2]);
        $this->actingAs(User::factory()->create());

        $this->get('/spiel')->assertOk();
        $this->get('/spiel')->assertOk();
        $this->get('/spiel')->assertTooManyRequests();

        $this->actingAs(User::factory()->create())->get('/spiel')->assertOk();
    }

    public function test_unknown_page_shows_german_error(): void
    {
        $this->get('/gibt-es-nicht')->assertNotFound()->assertSee('Seite nicht gefunden');
    }
}
