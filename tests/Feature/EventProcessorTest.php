<?php

namespace Tests\Feature;

use App\Enums\Building;
use App\Enums\EventStatus;
use App\Enums\EventType;
use App\Enums\OrderStatus;
use App\Game\Events\EventProcessor;
use App\Models\GameEvent;
use App\Models\Village;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class EventProcessorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-05-01 12:00:00.000');
    }

    private function buildEvent(Village $village, Building $building, int $level, string $due): GameEvent
    {
        $dueAt = CarbonImmutable::parse($due);
        $order = $village->buildOrders()->forceCreate([
            'building' => $building, 'target_level' => $level, 'wood' => 0, 'clay' => 0, 'iron' => 0,
            'starts_at' => now(), 'finishes_at' => $dueAt, 'status' => OrderStatus::Active,
        ]);

        return GameEvent::schedule(EventType::BuildFinished, $order->id, $dueAt);
    }

    public function test_events_run_by_time_not_by_id(): void
    {
        $village = Village::factory()->withBuildings()->create();
        // Absichtlich verkehrt herum angelegt, eine Millisekunde Abstand
        $later = $this->buildEvent($village, Building::Woodcutter, 3, '2026-05-01 13:00:00.002');
        $earlier = $this->buildEvent($village, Building::Woodcutter, 2, '2026-05-01 13:00:00.001');

        Carbon::setTestNow('2026-05-01 14:00:00');
        $this->assertSame(2, app(EventProcessor::class)->processDue(now()));

        // Verkehrt herum wäre die Abrechnung gescheitert und Stufe 2 übrig geblieben.
        $this->assertSame(3, $village->fresh()->level(Building::Woodcutter));
        $this->assertSame([EventStatus::Done, EventStatus::Done], [$later->fresh()->status, $earlier->fresh()->status]);
        $this->assertSame('13:00:00.002', $village->fresh()->resources_at->format('H:i:s.v'));
    }

    public function test_storage_limit_applies_until_the_moment_of_the_upgrade(): void
    {
        $village = Village::factory()->withBuildings()->create(['wood' => 1_200_000]);
        $this->buildEvent($village, Building::Storage, 2, '2026-05-01 13:00:00');

        Carbon::setTestNow('2026-05-01 14:00:00');
        app(EventProcessor::class)->processDue(now());

        // Bis 13 Uhr voll bei 1200, danach eine Stunde Produktion
        $village = $village->fresh();
        $village->settle(now());
        $this->assertSame(1_240_000, $village->wood);
    }

    public function test_events_are_not_processed_twice(): void
    {
        $village = Village::factory()->withBuildings()->create();
        $this->buildEvent($village, Building::Woodcutter, 2, '2026-05-01 12:00:00');

        $this->assertSame(1, app(EventProcessor::class)->processDue(now()));
        $this->assertSame(0, app(EventProcessor::class)->processDue(now()));
    }

    public function test_broken_event_is_retried_then_skipped(): void
    {
        $village = Village::factory()->withBuildings()->create();
        $broken = GameEvent::schedule(EventType::BuildFinished, 999_999, now());
        $healthy = $this->buildEvent($village, Building::Woodcutter, 2, '2026-05-01 12:00:00.001');
        Carbon::setTestNow('2026-05-01 12:00:01');
        $events = app(EventProcessor::class);

        for ($i = 1; $i <= 4; $i++) {
            $events->processDue(now());
            $this->assertSame($i, $broken->fresh()->attempts);
            $this->assertSame(EventStatus::Pending, $healthy->fresh()->status);
        }

        $events->processDue(now());
        $this->assertSame(EventStatus::Failed, $broken->fresh()->status);
        $this->assertSame(EventStatus::Done, $healthy->fresh()->status);
    }

    public function test_worker_command_processes_due_events(): void
    {
        $village = Village::factory()->withBuildings()->create();
        $this->buildEvent($village, Building::Farm, 2, '2026-05-01 12:00:00');

        $this->artisan('game:work --once')->expectsOutputToContain('1 Ereignisse')->assertSuccessful();

        $this->assertSame(2, $village->fresh()->level(Building::Farm));
    }
}
