<?php

namespace Tests\Feature;

use App\Enums\Building;
use App\Models\User;
use App\Models\Village;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private const array KEYS = ['previous' => '←', 'next' => '→', 'map' => 'k', 'village' => 'V', 'ranking' => '', 'troops' => 't'];

    private User $user;

    private Village $village;

    protected function setUp(): void
    {
        parent::setUp();
        $this->village = Village::factory()->withBuildings()->create(['name' => 'Bdorf']);
        $this->user = $this->village->user;
        $this->actingAs($this->user);
    }

    /** @return array<string, array{url: string}> */
    private function targets(string $url): array
    {
        preg_match('/data-hotkeys="([^"]*)"/', (string) $this->get($url)->assertOk()->getContent(), $match);

        return json_decode(html_entity_decode($match[1]), true);
    }

    public function test_hotkeys_have_defaults_and_can_be_changed(): void
    {
        // Mit nur einem Dorf gibt es nichts zu wechseln.
        $this->assertSame(['m', 'v', 'r', 't', 's'], array_keys($this->targets('/spiel/rangliste')));

        $this->post('/einstellungen', ['hotkeys' => self::KEYS, 'day_night' => '1'])->assertRedirect('/einstellungen')->assertSessionHasNoErrors();
        $this->assertSame(['k', 'v', 't', 's'], array_keys($this->targets('/spiel/rangliste')));
        $this->assertStringEndsWith('/spiel/karte', $this->targets('/spiel/rangliste')['k']['url']);
        $this->get('/einstellungen')->assertOk()->assertSee('value="k"', false);
        $this->assertNull(User::factory()->create()->fresh()->settings);

        $this->post('/einstellungen', ['hotkeys' => self::KEYS, 'reset' => '1']);
        $this->assertSame('m', $this->user->fresh()->hotkeys()['map']);
    }

    public function test_new_default_keys_do_not_replace_own_ones(): void
    {
        // Vor dem Simulator gespeichert, S ist schon vergeben.
        $this->user->forceFill(['settings' => ['hotkeys' => [...self::KEYS, 'map' => 's'], 'day_night' => true]])->save();
        $this->assertStringEndsWith('/spiel/karte', $this->targets('/spiel/rangliste')['s']['url']);
        $this->assertSame('', $this->user->hotkeys()['simulator']);
    }

    public function test_resources_show_production_and_store(): void
    {
        $this->get('/spiel')->assertOk()->assertSee('pro Stunde</strong>', false)->assertSee('Platz für je')->assertSee('/img/resources.svg', false)->assertSee('/img/farmer.svg', false)
            ->assertSee('aria-label="Einstellungen"', false)->assertDontSee('Dunkler Modus');
    }

    public function test_arrows_lead_to_the_neighbours_of_the_current_village(): void
    {
        $a = Village::factory()->withBuildings()->create(['user_id' => $this->user->id, 'name' => 'Adorf']);
        $c = Village::factory()->withBuildings()->create(['user_id' => $this->user->id, 'name' => 'Cdorf']);

        foreach ([[$a, $c, $this->village], [$this->village, $a, $c], [$c, $this->village, $a]] as [$current, $previous, $next]) {
            $this->get("/spiel/dorf/{$current->id}")->assertOk();
            $targets = $this->targets('/spiel/karte');
            $this->assertStringEndsWith("/spiel/dorf/{$previous->id}", $targets['←']['url']);
            $this->assertStringEndsWith("/spiel/dorf/{$next->id}", $targets['→']['url']);
        }
    }

    public function test_invalid_keys_are_refused(): void
    {
        foreach (['map' => ['ab', '"', '<', ['m']], 'ranking' => ['T', '←']] as $name => $values) {
            foreach ($values as $value) {
                $this->post('/einstellungen', ['hotkeys' => [...self::KEYS, $name => $value]])->assertSessionHasErrors();
            }
        }
        $this->post('/einstellungen', ['hotkeys' => [...self::KEYS, 'fremd' => 'x']])->assertSessionHasErrors('hotkeys');
        $this->post('/einstellungen')->assertSessionHasErrors('hotkeys');
        $this->assertNull($this->user->fresh()->settings);

        auth()->logout();
        $this->get('/einstellungen')->assertRedirect('/anmelden');
    }

    public function test_protection_notice_can_be_hidden_and_shown_again(): void
    {
        $this->get('/spiel')->assertDontSee('Anfängerschutz');
        $this->protect($this->user, now()->addDay());
        $this->get('/spiel')->assertSee('Dein Anfängerschutz gilt bis');

        $this->from('/spiel')->post('/einstellungen/anfaengerschutz')->assertRedirect('/spiel');
        $this->get('/spiel')->assertDontSee('Anfängerschutz');
        $this->assertTrue($this->user->isProtected());

        // Der Schalter in den Einstellungen holt den Hinweis zurück und schaltet ihn auch aus.
        $this->get('/einstellungen')->assertSee('name="show_protection" value="1" >', false);
        $this->post('/einstellungen', ['hotkeys' => self::KEYS, 'show_protection' => '1'])->assertSessionHasNoErrors();
        $this->get('/einstellungen')->assertSee('name="show_protection" value="1" checked>', false);
        $this->get('/spiel')->assertSee('Dein Anfängerschutz gilt bis');
        $this->post('/einstellungen', ['hotkeys' => self::KEYS]);
        $this->get('/spiel')->assertDontSee('Anfängerschutz');
    }

    public function test_night_can_be_switched_off(): void
    {
        Carbon::setTestNow('2026-05-01 23:00');
        $this->get('/spiel')->assertSee('class="scene night"', false);
        $this->post('/einstellungen', ['hotkeys' => self::KEYS])->assertSessionHasNoErrors();
        $this->get('/spiel')->assertOk()->assertDontSee('scene night', false)->assertDontSee('Die Sonne geht')->assertDontSee('data-reload-after', false);
        $this->post('/einstellungen', ['hotkeys' => self::KEYS, 'day_night' => '1']);
        $this->get('/spiel')->assertSee('class="scene night"', false);
    }

    public function test_dark_mode_is_part_of_the_settings(): void
    {
        $this->get('/einstellungen')->assertSee('data-system', false);
        $this->post('/einstellungen', ['hotkeys' => self::KEYS])->assertSessionHasNoErrors()->assertCookieMissing('theme');
        $this->post('/einstellungen', ['hotkeys' => self::KEYS, 'theme' => 'dark'])->assertPlainCookie('theme', 'dark');
        $this->withUnencryptedCookie('theme', 'dark')->get('/einstellungen')->assertDontSee('data-system', false)->assertSee('data-dark checked', false);
        $this->post('/einstellungen', ['hotkeys' => self::KEYS, 'theme' => 'pink'])->assertSessionHasErrors('theme');
    }

    public function test_headquarters_hides_complete_buildings_only(): void
    {
        $village = Village::factory()->withBuildings(['farm' => Building::Farm->maxLevel(), 'storage' => Building::Storage->maxLevel() - 1])
            ->create(['user_id' => $this->user->id]);
        $this->get("/spiel/dorf/{$village->id}/gebaeude/headquarters")->assertOk()
            ->assertDontSee('id="gebaeude-farm"', false)->assertSee('id="gebaeude-storage"', false)->assertSee('Vollständig ausgebaut: Bauernhof.');
        $this->get("/spiel/dorf/{$this->village->id}/gebaeude/headquarters")->assertSee('id="gebaeude-farm"', false)->assertDontSee('Vollständig ausgebaut');
    }
}
