<?php

namespace App\Game;

use App\Enums\Building;
use App\Exceptions\DefeatedException;
use App\Exceptions\GameRuleException;
use App\Models\User;
use App\Models\Village;
use App\Models\World;
use App\Models\WorldPlayer;
use App\Social\Tribes;
use Illuminate\Support\Facades\DB;

class VillageFounder
{
    public function __construct(
        private readonly Construction $construction,
        private readonly WorldMap $map,
        private readonly Worlds $worlds,
        private readonly Economy $economy,
    ) {}

    /**
     * Liefert das erste Dorf des Spielers in der aktuellen Welt und gründet es,
     * falls er dort noch nie eines hatte.
     *
     * @param  bool  $restart  auch nach dem Verlust des letzten Dorfs neu gründen
     *
     * @throws DefeatedException wenn er sein letztes Dorf verloren hat
     */
    public function ensureVillage(User $user, bool $restart = false): Village
    {
        return $user->villages()->oldest('id')->first()
            ?? DB::transaction(function () use ($user, $restart): Village {
                // Sperrt den Spieler, damit zwei gleichzeitige Anfragen nicht
                // zwei Startdörfer ergeben.
                User::whereKey($user->id)->lockForUpdate()->firstOrFail();

                // Mit Sperre lesen: zeigt auch Dörfer, die gerade erst entstanden sind.
                $village = $user->villages()->oldest('id')->lockForUpdate()->first();
                if ($village === null && ! $restart && $this->hasPlayed($user)) {
                    throw new DefeatedException($this->worlds->id());
                }

                return $village ?? $this->foundFor($user);
            }, 3);
    }

    /** Spielt hier mit, vielleicht ohne Dorf. Wer die Welt verlassen hat, zählt nicht. */
    public function hasPlayed(User $user): bool
    {
        return WorldPlayer::where('user_id', $user->id)->where('world_id', $this->worlds->id())->exists();
    }

    /** Verlässt die aktuelle Welt. Das geht nur ohne Dorf. */
    public function leaveWorld(User $user, Tribes $tribes): void
    {
        DB::transaction(function () use ($user, $tribes): void {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($user->villages()->lockForUpdate()->exists()) {
                throw new GameRuleException('Du hast in dieser Welt noch ein Dorf.');
            }
            $me = $user->membership()->first();
            if ($me !== null) {
                $tribes->depart($me);
            }
            WorldPlayer::where('user_id', $user->id)->where('world_id', $this->worlds->id())->update(['left_at' => now(), 'protected_until' => null]);
        }, 3);
    }

    /** Startdorf mit Anfängerschutz, auch für Spieler, die ihr letztes Dorf verloren haben. */
    private function foundFor(User $user): Village
    {
        $this->checkRoom($user);

        $protectedUntil = now()->addSeconds((int) round($this->worlds->current()->protection_hours * 3600));
        WorldPlayer::upsert(
            [['world_id' => $this->worlds->id(), 'user_id' => $user->id, 'protected_until' => $protectedUntil, 'joined_at' => now(), 'left_at' => null]],
            ['user_id', 'world_id'],
            ['protected_until', 'left_at'],
        );

        return $this->found($user, "Dorf von {$user->name}", $this->startLevels());
    }

    /** Zum Ausprobieren: alle Gebäude auf höchster Stufe und ein volles Lager. Der Aufrufer prüft die Rechte. */
    public function foundTestVillage(User $user): Village
    {
        return DB::transaction(function () use ($user): Village {
            World::lockForUpdate()->findOrFail($this->worlds->id())->mustRun();
            $levels = array_map(fn (array $building): int => $building['max'], config('game.buildings'));
            $full = $this->economy->storageCapacity($levels[Building::Storage->value]);

            return $this->found($user, 'Testdorf', $levels, ['wood' => $full, 'clay' => $full, 'iron' => $full]);
        });
    }

    /** Wer schon dabei ist, darf immer zurück. Sonst zählt das Spielerlimit der Welt. */
    private function checkRoom(User $user): void
    {
        // Erst sperren, dann zählen: Zwei neue Spieler dürfen sich nicht den letzten Platz teilen.
        $world = World::lockForUpdate()->findOrFail($this->worlds->id());
        $world->mustRun();
        if ($world->max_players === null) {
            return;
        }
        $players = WorldPlayer::where('world_id', $world->id)->lockForUpdate()->pluck('user_id');
        if ($players->doesntContain($user->id) && $world->isFull($players->count())) {
            throw new GameRuleException('Diese Welt ist voll.');
        }
    }

    /**
     * Ergänzt verlassene Dörfer, bis es für die Zahl der Spielerdörfer genug gibt.
     *
     * @return int Anzahl der neuen Dörfer
     */
    public function replenishAbandoned(int $limit = 100): int
    {
        $rules = config('game.world.abandoned');
        $here = Village::where('world_id', $this->worlds->id());
        $players = $here->clone()->whereNotNull('user_id')->distinct()->count('user_id');
        $missing = $rules['initial'] + $this->worlds->current()->abandoned_per_player * $players - $here->clone()->whereNull('user_id')->count();
        // Die Karte nie weiter füllen als vorgesehen, neue Spieler brauchen Platz.
        $free = (int) (config('game.world.size') ** 2 * config('game.world.settlement_density')) - $here->count();
        $count = max(0, min($missing, $free, $limit));

        for ($i = 0; $i < $count; $i++) {
            $levels = [];
            foreach ($rules['levels'] as $building => [$min, $max]) {
                $levels[$building] = random_int($min, $max);
            }
            $founded = DB::transaction(function () use ($rules, $levels): bool {
                // Mit Sperre: Die Welt kann in diesem Moment zu Ende gehen.
                if (World::lockForUpdate()->findOrFail($this->worlds->id())->isFinished()) {
                    return false;
                }
                $this->found(null, $rules['name'], $levels);

                return true;
            }, 3);
            if (! $founded) {
                return $i;
            }
        }

        return $count;
    }

    /** @return array<string, int> */
    private function startLevels(): array
    {
        return array_map(fn (array $building): int => $building['start'], config('game.buildings'));
    }

    /**
     * @param  array<string, int>  $levels
     * @param  array<string, int>|null  $resources  ohne Angabe die eines neuen Dorfs
     */
    private function found(?User $user, string $name, array $levels, ?array $resources = null): Village
    {
        return $this->map->settle(function (int $x, int $y) use ($user, $name, $levels, $resources): Village {
            $stock = array_map(fn (int $amount): int => $amount * Economy::MILLI, $resources ?? config('game.economy.start_resources'));

            $village = new Village;
            $village->forceFill([
                'world_id' => $this->worlds->id(),
                'user_id' => $user?->id,
                'name' => $name,
                'x' => $x,
                'y' => $y,
                ...$stock,
                'resources_at' => now(),
                'loyalty_at' => now(),
                // Zufällig versetzt, damit nicht alle Dörfer gleichzeitig wachsen
                'grown_at' => $user ? null : now()->subSeconds(random_int(0, $this->worlds->current()->growthSeconds() ?? 0)),
                'points' => $this->construction->points($levels),
            ])->save();

            foreach (array_filter($levels) as $building => $level) {
                $village->buildings()->forceCreate(['building' => Building::from($building), 'level' => $level]);
            }

            return $village->refresh();
        });
    }
}
