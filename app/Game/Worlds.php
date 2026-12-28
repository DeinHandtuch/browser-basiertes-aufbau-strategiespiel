<?php

namespace App\Game;

use App\Models\World;
use Closure;

/**
 * Merkt sich, in welcher Welt gerade gerechnet wird. Tempo, Karte, Stämme und
 * Ranglisten richten sich danach.
 *
 * Gesetzt wird die Welt an drei Stellen: von EnterWorld für die Seite eines
 * Spielers, von VillageLock beim Sperren von Dörfern und vom Worker.
 */
class Worlds
{
    private ?World $current = null;

    /** @var array<int, World> */
    private array $known = [];

    /** Ohne Angabe die älteste Welt. */
    public function current(): World
    {
        return $this->current ??= World::oldest('id')->firstOrFail();
    }

    public function id(): int
    {
        return $this->current()->id;
    }

    public function use(World|int $world): void
    {
        $this->current = is_int($world) ? $this->find($world) : $world;
    }

    /**
     * Führt etwas in einer Welt aus und kehrt danach in die vorige zurück.
     *
     * @template T
     *
     * @param  Closure(): T  $action
     * @return T
     */
    public function run(World|int|null $world, Closure $action): mixed
    {
        $before = $this->current;
        if ($world !== null) {
            $this->use($world);
        }

        try {
            return $action();
        } finally {
            $this->current = $before;
        }
    }

    public function speed(): float
    {
        return $this->current()->speed;
    }

    public function troopSpeed(): float
    {
        return $this->current()->troop_speed;
    }

    public function loyaltyPerHour(int $worldId): float
    {
        $world = $this->find($worldId);

        return $world->isFinished() ? 0 : $world->loyalty_per_hour;
    }

    /** Einstellungen neu laden, falls ein Admin sie geändert hat. */
    public function forget(): void
    {
        $this->known = [];
        $this->current = $this->current?->fresh();
    }

    /** Tempo der Rohstoffe. In einer beendeten Welt wächst nichts mehr. */
    public function productionSpeed(?int $worldId = null): float
    {
        $world = $worldId === null ? $this->current() : $this->find($worldId);

        return $world->isFinished() ? 0 : $world->speed;
    }

    private function find(int $id): World
    {
        return $this->current?->id === $id ? $this->current : $this->known[$id] ??= World::findOrFail($id);
    }
}
