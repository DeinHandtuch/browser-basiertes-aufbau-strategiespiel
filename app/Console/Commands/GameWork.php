<?php

namespace App\Console\Commands;

use App\Game\AbandonedGrowth;
use App\Game\Events\EventProcessor;
use App\Game\VillageFounder;
use App\Game\Worlds;
use App\Models\World;
use App\Moderation\Housekeeping;
use App\Moderation\MultiAccountDetector;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('game:work {--once : Nur einmal alles Fällige abarbeiten} {--max-time=3600 : Nach so vielen Sekunden neu starten lassen}')]
#[Description('Arbeitet fällige Spielereignisse ab')]
class GameWork extends Command
{
    private bool $stop = false;

    public function handle(EventProcessor $events, VillageFounder $founder, AbandonedGrowth $growth, MultiAccountDetector $detector, Housekeeping $housekeeping, Worlds $worlds): int
    {
        if ($this->option('once')) {
            $this->info($events->processDue(now()).' Ereignisse abgearbeitet.');
            foreach (World::whereNull('finished_at')->oldest('id')->get() as $world) {
                $this->info("{$world->name}: ".$worlds->run($world, fn (): int => $founder->replenishAbandoned()).' verlassene Dörfer angelegt.');
                $this->info("{$world->name}: ".$worlds->run($world, fn (): int => $growth->run($world)).' verlassene Dörfer ausgebaut.');
            }

            $events->watchGoals();
            $this->info($detector->run().' Hinweise auf Mehrfachkonten.');
            $housekeeping->run();

            return self::SUCCESS;
        }

        $this->trap([SIGTERM, SIGINT], function (): void {
            $this->stop = true;
        });

        $settings = $this->settingsVersion();
        $endsAt = time() + (int) $this->option('max-time');

        $nextReplenish = 0;
        $nextMaintenance = 0;
        $nextGoals = 0;

        // Docker startet den Worker nach dem Ende neu. So übernimmt er auch
        // Änderungen an den Einstellungen, etwa am Tempofaktor.
        while (! $this->stop && time() < $endsAt && $settings === $this->settingsVersion()) {
            if ($events->processDue(now(), waitSeconds: 1) === 0) {
                usleep(500_000);
            }
            if (time() >= $nextGoals) {
                rescue(fn () => $events->watchGoals());
                $nextGoals = time() + 10;
            }
            if (time() >= $nextReplenish) {
                // Immer frisch laden: Neue Welten und geändertes Wachstum gelten sofort.
                foreach (World::whereNull('finished_at')->oldest('id')->get() as $world) {
                    rescue(fn () => $worlds->run($world, function () use ($founder, $growth, $world): void {
                        $founder->replenishAbandoned();
                        $growth->run($world);
                    }));
                }
                $nextReplenish = time() + 30;
            }
            if (time() >= $nextMaintenance) {
                // Ein Fehler hier darf die Spielereignisse nicht aufhalten.
                rescue(fn () => $detector->run());
                rescue(fn () => $housekeeping->run());
                $nextMaintenance = time() + 3600;
            }
        }

        return self::SUCCESS;
    }

    private function settingsVersion(): string
    {
        clearstatcache();
        $files = [base_path('.env'), ...glob(config_path('game/*.php'))];

        return implode(',', array_map(fn (string $file): int => (int) @filemtime($file), $files));
    }
}
