<?php

namespace Tests\Feature;

use App\Enums\FlagStatus;
use App\Models\MultiAccountFlag;
use App\Models\TradeTransport;
use App\Models\User;
use App\Models\Village;
use App\Moderation\Housekeeping;
use App\Moderation\LoginTracker;
use App\Moderation\MultiAccountDetector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MultiAccountTest extends TestCase
{
    use RefreshDatabase;

    private User $a;

    private User $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = User::factory()->create();
        $this->b = User::factory()->create();
    }

    private function login(User $user, string $ip = '203.0.113.5', string $agent = 'Firefox', int $daysAgo = 0): void
    {
        $this->travelTo(now()->subDays($daysAgo), fn () => app(LoginTracker::class)
            ->record($user, Request::create('/', server: ['REMOTE_ADDR' => $ip, 'HTTP_USER_AGENT' => $agent])));
    }

    private function deliver(User $from, User $to, int $wood): void
    {
        $village = fn (User $user): Village => $user->villages()->first() ?? Village::factory()->create(['user_id' => $user->id]);
        TradeTransport::forceCreate(['origin_village_id' => $village($from)->id, 'target_village_id' => $village($to)->id, 'wood' => $wood,
            'merchants' => 1, 'departs_at' => now(), 'arrives_at' => now(), 'returns_at' => now(), 'status' => 'done']);
    }

    private function detect(): ?MultiAccountFlag
    {
        app(MultiAccountDetector::class)->run();

        return MultiAccountFlag::first();
    }

    public function test_login_is_recorded(): void
    {
        $this->post('/anmelden', ['email' => $this->a->email, 'password' => 'password']);
        $this->get('/spiel');

        $row = (array) DB::table('player_logins')->sole();
        $this->assertSame($this->a->id, $row['user_id']);
        $this->assertSame('127.0.0.1', $row['ip']);
        $this->assertNotSame(substr(hash('sha256', '127.0.0.1'), 0, 32), $row['ip_hash']);
    }

    public function test_same_device_on_several_days_is_flagged(): void
    {
        foreach (range(0, 2) as $day) {
            $this->login($this->a, daysAgo: $day);
            $this->login($this->b, daysAgo: $day);
        }
        $this->assertNull($this->detect()); // 3 x 12 = 36

        $this->login($this->a, daysAgo: 3);
        $this->login($this->b, daysAgo: 3);
        $this->assertSame(48, $this->detect()->score);
    }

    public function test_shared_household_alone_is_not_enough(): void
    {
        foreach (range(0, 9) as $day) {
            $this->login($this->a, daysAgo: $day);
            $this->login($this->b, agent: 'Safari', daysAgo: $day);
        }
        $this->assertNull($this->detect());

        // Aber zusammen mit einseitigen Lieferungen
        $this->deliver($this->a, $this->b, 5000);
        $flag = $this->detect();
        $this->assertSame(70, $flag->score);
        $this->assertSame(['days' => 10, 'browser_days' => 0, 'from_a' => 5000, 'from_b' => 0], $flag->evidence);
    }

    public function test_fair_trade_and_different_networks_are_fine(): void
    {
        $this->login($this->a);
        $this->login($this->b);
        $this->deliver($this->a, $this->b, 5000);
        $this->deliver($this->b, $this->a, 4000);
        $this->assertNull($this->detect());

        $c = User::factory()->create();
        $this->login($c, '198.51.100.7');
        $this->deliver($c, $this->b, 90_000);
        $this->assertNull($this->detect());
    }

    public function test_crowded_networks_do_not_count(): void
    {
        config(['game.moderation.max_shared_players' => 2]);
        $third = User::factory()->create();
        foreach (range(0, 4) as $day) {
            foreach ([$this->a, $this->b, $third] as $user) {
                $this->login($user, daysAgo: $day);
            }
        }
        $this->assertNull($this->detect());
    }

    public function test_ipv6_counts_by_connection(): void
    {
        $this->login($this->a, '2001:db8:1:2:aaaa::1');
        $this->login($this->b, '2001:db8:1:2:bbbb::2');
        $this->login(User::factory()->create(), '2001:db8:1:3::1');

        $this->assertSame(2, DB::table('player_logins')->distinct()->count('ip_hash'));
    }

    public function test_a_decision_is_not_reopened(): void
    {
        foreach (range(0, 4) as $day) {
            $this->login($this->a, daysAgo: $day);
            $this->login($this->b, daysAgo: $day);
        }
        $this->detect()->forceFill(['status' => FlagStatus::Harmless])->save();

        $this->assertSame(FlagStatus::Harmless, $this->detect()->status);
        $this->assertDatabaseCount('multi_account_flags', 1);
    }

    public function test_housekeeping_deletes_only_old_data(): void
    {
        $this->login($this->a, daysAgo: 31);
        $this->login($this->a);
        $this->deliver($this->a, $this->b, 5);
        $this->travel(29)->days();
        app(Housekeeping::class)->run();
        $this->assertDatabaseCount('player_logins', 1);
        $this->assertDatabaseCount('trade_transports', 1);

        $this->travel(2)->days();
        app(Housekeeping::class)->run();
        $this->assertDatabaseCount('player_logins', 0);
        $this->assertDatabaseCount('trade_transports', 0);
    }
}
