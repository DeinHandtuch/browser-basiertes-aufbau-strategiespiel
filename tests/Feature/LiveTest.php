<?php

namespace Tests\Feature;

use App\Enums\MovementType;
use App\Game\Garrison;
use App\Game\Movements;
use App\Models\Conversation;
use App\Models\TradeTransport;
use App\Models\User;
use App\Models\Village;
use App\Models\World;
use App\Models\WorldPlayer;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class LiveTest extends TestCase
{
    use RefreshDatabase;

    private const array LIVE = ['X-Live' => '1', 'Accept' => 'application/json'];

    private Village $mine;

    private Village $theirs;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-05-01 12:00:00.000');
        $this->mine = Village::factory()->withBuildings(['market' => 5])->create(['x' => 100, 'y' => 100]);
        $this->theirs = Village::factory()->withBuildings(['market' => 5])->create(['x' => 100, 'y' => 101, 'wood' => 500_000]);
    }

    /** @return array<string, mixed> */
    private function news(): array
    {
        return $this->actingAs($this->mine->user)->get("/spiel/neues?welt={$this->mine->world_id}", self::LIVE)->assertOk()->json();
    }

    /** Der Stand, mit dem eine Seite geladen wird. */
    private function onPage(string $url): array
    {
        $html = $this->actingAs($this->mine->user)->get($url)->assertOk()->getContent();
        $this->assertSame(1, preg_match('/ data-news="([^"]*)"/', $html, $match));

        return json_decode(html_entity_decode($match[1]), true);
    }

    private function launch(MovementType $type, Village $from, Village $to, string $arrival): void
    {
        app(Garrison::class)->add($from->id, $from->id, ['axeman' => 10, 'scout' => 10]);
        app(Movements::class)->start($type, $from->id, $from->id, $to->id, [$type === MovementType::Spy ? 'scout' : 'axeman' => 5], CarbonImmutable::now(), CarbonImmutable::parse("2026-05-01 {$arrival}"));
    }

    public function test_page_and_query_agree_when_nothing_happened(): void
    {
        foreach (['/spiel', '/spiel/doerfer', '/spiel/berichte', '/spiel/nachrichten', '/spiel/markt', '/spiel/karte'] as $url) {
            $page = $this->followingRedirects()->onPage($url);
            $this->assertSame($this->news(), $page, $url);
        }
    }

    public function test_messages_are_announced_and_opening_them_settles(): void
    {
        $before = $this->news();
        $this->actingAs($this->theirs->user)->post('/spiel/nachrichten', ['to' => $this->mine->user->name, 'subject' => 'Hallo', 'body' => 'Text'])->assertSessionHasNoErrors();

        $news = $this->news();
        $this->assertSame([0, 1], [$before['messages'], $news['messages']]);
        $this->assertGreaterThan($before['lastMessage'], $news['lastMessage']);

        // Die offene Unterhaltung gilt sofort als gelesen, die Seite fragt danach nicht noch einmal.
        $page = $this->onPage('/spiel/nachrichten/'.Conversation::sole()->id);
        $this->assertSame(0, $page['messages']);
        $this->assertSame($page, $this->news());
    }

    public function test_attacks_and_their_reports_are_announced_but_scouts_are_not(): void
    {
        $quiet = $this->news();
        $this->launch(MovementType::Spy, $this->theirs, $this->mine, '15:00:00');
        $this->assertSame($quiet, $this->news());

        $this->launch(MovementType::Attack, $this->theirs, $this->mine, '13:00:00');
        $news = $this->news();
        $this->assertSame(1, $news['attacks']);
        $this->assertStringEndsWith("/spiel/dorf/{$this->mine->id}#truppenbewegungen", $news['attackUrl']);

        // Die Abfrage selbst arbeitet Fälliges ab.
        Carbon::setTestNow('2026-05-01 13:00:00');
        $news = $this->news();
        $this->assertSame([0, null, 1], [$news['attacks'], $news['attackUrl'], $news['reports']]);
    }

    public function test_deliveries_are_announced(): void
    {
        $before = $this->news();
        $this->actingAs($this->theirs->user)->post("/spiel/dorf/{$this->theirs->id}/markt/senden", ['x' => 100, 'y' => 100, 'goods' => ['wood' => 100]])->assertSessionHasNoErrors();
        $this->assertSame([0, TradeTransport::sole()->id], [$before['lastTransport'], $this->news()['lastTransport']]);
    }

    public function test_query_does_not_touch_the_session_or_the_activity(): void
    {
        $user = $this->mine->user;
        $this->actingAs($user)->post("/spiel/dorf/{$this->mine->id}/umbenennen", ['name' => 'Neuheim']);
        User::whereKey($user->id)->update(['last_active_at' => now()->subDay()]);
        $user->refresh();

        $this->news();
        $this->assertTrue($user->fresh()->last_active_at->lt(now()->subHour()));
        // Die Meldung wartet noch auf die nächste richtige Seite.
        $this->get("/spiel/dorf/{$this->mine->id}")->assertSee('Dein Dorf hat einen neuen Namen.');
    }

    public function test_a_page_asks_for_its_own_world_only(): void
    {
        $user = $this->mine->user;
        WorldPlayer::insertOrIgnore(['world_id' => $this->mine->world_id, 'user_id' => $user->id]);
        $other = World::forceCreate(['name' => 'Andere', 'speed' => 1, 'abandoned_speed' => 1, 'is_open' => true]);
        $this->actingAs($user)->post("/welten/{$other->id}")->assertSessionHasNoErrors();

        $this->assertSame($this->mine->world_id, $this->news()['world']);
        $this->assertSame($other->id, $this->get("/spiel/neues?welt={$other->id}", self::LIVE)->json('world'));
        // Danach ist der Spieler trotzdem noch in der Welt, die er gewählt hat.
        $this->assertSame($other->id, $this->followingRedirects()->onPage('/spiel')['world']);
    }

    public function test_only_players_may_ask_and_not_endlessly(): void
    {
        $this->get('/spiel/neues', self::LIVE)->assertUnauthorized();

        config(['game.security.limits.live_per_minute' => 2, 'game.security.limits.requests_per_minute' => 1]);
        $this->news();
        $this->news();
        $this->get('/spiel/neues', self::LIVE)->assertTooManyRequests();
        // Eigene Grenze: Normale Seiten gehen weiter.
        $this->get('/spiel/doerfer')->assertOk();
    }
}
