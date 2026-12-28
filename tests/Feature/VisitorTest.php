<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Moderation\Housekeeping;
use App\Support\BrowserInfo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** IP-Adressen in der Verwaltung und die Tabellen im Ordner "besucher". */
class VisitorTest extends TestCase
{
    use RefreshDatabase;

    private const string FIREFOX = 'Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0';

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-01 12:00:00');
        $this->folder = sys_get_temp_dir().'/besucher-'.bin2hex(random_bytes(6));
        config(['game.moderation.visitors.enabled' => true, 'game.moderation.visitors.folder' => $this->folder]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    /** @param array<string, string> $headers */
    private function visit(string $path = '/', string $ip = '203.0.113.5', string $agent = self::FIREFOX, array $headers = [], bool $newSession = true): void
    {
        if ($newSession) {
            $this->flushSession();
        }
        $this->withServerVariables(['REMOTE_ADDR' => $ip])->get($path, ['User-Agent' => $agent, ...$headers]);
    }

    /** @return list<array<string, string>> */
    private function rows(string $day = '2026-05-01'): array
    {
        $file = "{$this->folder}/besucher-{$day}.csv";
        if (! is_file($file)) {
            return [];
        }
        $content = (string) file_get_contents($file);
        $this->assertStringStartsWith("\xEF\xBB\xBFDatum;", $content);
        $handle = fopen('php://memory', 'r+');
        fwrite($handle, substr($content, 3));
        rewind($handle);
        $head = fgetcsv($handle, separator: ';', escape: '');
        for ($rows = []; $row = fgetcsv($handle, separator: ';', escape: ''); $rows[] = array_combine($head, $row));

        return $rows;
    }

    public function test_every_visitor_is_listed_once_a_day(): void
    {
        $this->visit('/impressum', headers: ['Accept-Language' => 'de-DE,de;q=0.9', 'Referer' => 'https://example.com/seite?q=geheim', 'Sec-CH-UA-Platform' => '"Linux"']);
        $row = $this->rows()[0];
        $this->assertSame(['01.05.2026', '14:00:00', '203.0.113.5', '', 'Firefox 140', 'Linux', 'Computer', 'de-DE,de;q=0.9', 'https://example.com/seite', '/impressum', self::FIREFOX, '"Linux"'],
            array_values(array_diff_key($row, ['Fingerabdruck' => 0])));

        // Dieselbe Person, auch ohne Cookies, zählt nur einmal.
        $this->visit(headers: ['Accept-Language' => 'de-DE,de;q=0.9', 'Sec-CH-UA-Platform' => '"Linux"']);
        $this->assertCount(1, $this->rows());
        $this->visit(ip: '203.0.113.6');
        $this->assertCount(2, $this->rows());
        $this->assertNotSame($row['Fingerabdruck'], $this->rows()[1]['Fingerabdruck']);

        $this->travel(1)->days();
        $this->visit(newSession: false);
        $this->assertCount(1, $this->rows('2026-05-02'));

        config(['game.moderation.visitors.enabled' => false]);
        $this->visit(ip: '203.0.113.7');
        $this->assertCount(1, $this->rows('2026-05-02'));
    }

    public function test_players_appear_with_their_name(): void
    {
        $this->actingAs(User::factory()->create(['name' => 'Gustav']));
        $this->visit('/konto', newSession: false);
        $this->visit('/konto', newSession: false);
        $this->assertSame(['Gustav'], array_column($this->rows(), 'Spieler'));
    }

    public function test_secrets_in_addresses_are_not_stored(): void
    {
        $this->visit('/passwort-neu/geheim123?email=a@example.com');
        $this->assertSame('/passwort-neu/{token}', $this->rows()[0]['Erste Seite']);
        $this->assertStringNotContainsString('geheim123', (string) file_get_contents("{$this->folder}/besucher-2026-05-01.csv"));
    }

    public function test_hostile_input_cannot_break_the_table(): void
    {
        $this->visit(agent: "=HYPERLINK(\"http://x\";\"y\")\t\xFF", headers: ['Accept-Language' => '@SUM(1)', 'Referer' => str_repeat('a', 2000)]);
        $row = $this->rows()[0];
        $this->assertStringStartsWith("'=HYPERLINK", $row['Browserkennung']);
        $this->assertStringStartsWith("'@SUM", $row['Sprachen']);
        $this->assertSame(500, strlen($row['Kam von']));

        config(['game.moderation.visitors.max_per_address' => 3]);
        for ($i = 0; $i < 6; $i++) {
            $this->visit(agent: "Wechsel {$i}");
        }
        $this->assertCount(3, $this->rows());
    }

    public function test_a_broken_folder_does_not_lock_anyone_out(): void
    {
        config(['game.moderation.visitors.folder' => '/proc/geht-nicht']);
        $this->get('/')->assertOk();
    }

    public function test_old_files_are_deleted_and_others_stay(): void
    {
        mkdir($this->folder);
        foreach (['besucher-2026-04-16.csv', 'besucher-2026-04-17.csv', 'meine-notizen.csv'] as $file) {
            touch("{$this->folder}/{$file}");
        }
        app(Housekeeping::class)->run();
        $this->assertSame(['besucher-2026-04-17.csv', 'meine-notizen.csv'], array_map(basename(...), glob("{$this->folder}/*")));
    }

    public function test_only_admins_see_addresses(): void
    {
        $player = User::factory()->create(['name' => 'Gustav']);
        $other = User::factory()->create(['name' => 'Berta']);
        $this->actingAs($player)->visit('/konto', newSession: false);
        $this->actingAs($other)->visit('/konto', '198.51.100.9', '<script>alert(1)</script>', newSession: false);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1']);

        foreach ([UserRole::Player, UserRole::Moderator] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->withSession(['auth.password_confirmed_at' => time()])
                ->get('/verwaltung/zugriffe')->assertNotFound();
        }
        $this->get("/verwaltung/spieler/{$player->id}")->assertOk()->assertDontSee('203.0.113.5')->assertDontSee('Zugriffe');

        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))->withSession(['auth.password_confirmed_at' => time()]);
        $this->get('/verwaltung/zugriffe')->assertOk()->assertSee('203.0.113.5')->assertSee('Firefox 140 · Linux · Computer')
            ->assertSee('198.51.100.9')->assertDontSee('<script>alert(1)', false);
        $this->get("/verwaltung/spieler/{$player->id}")->assertSee('203.0.113.5')->assertDontSee('198.51.100.9');
        $this->get('/verwaltung/zugriffe?suche=Gus')->assertSee('203.0.113.5')->assertDontSee('198.51.100.9');
        $this->get('/verwaltung/zugriffe?suche=198.51')->assertSee('Berta')->assertDontSee('Gustav');
        $this->get('/verwaltung/zugriffe?suche[]=x')->assertOk();
        $this->get('/verwaltung/zugriffe?suche=%25')->assertSee('Keine Einträge');
    }

    public function test_browsers_are_recognised(): void
    {
        foreach ([
            'Edge 130 · Windows · Computer' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36 Edg/130.0.0.0',
            'Chrome 131 · Android · Handy' => 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36',
            'Safari 18 · iOS · Handy' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1',
            'Safari 18 · macOS · Computer' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Safari/605.1.15',
            'Unbekannt · Unbekannt · Programm' => 'curl/8.5.0',
            'Unbekannt · Unbekannt · Unbekannt' => '',
        ] as $label => $agent) {
            $this->assertSame($label, BrowserInfo::from($agent)->label());
        }
    }
}
