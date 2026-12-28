<?php

namespace App\Game;

use App\Enums\Building;
use App\Enums\Resource;
use App\Enums\Unit;
use App\Game\Combat\CombatRules;
use App\Support\Format;

/**
 * Erklärt ein Gebäude: was es bewirkt, was es braucht und was es kostet.
 */
final readonly class BuildingInfo
{
    public function __construct(
        private Economy $economy,
        private Construction $construction,
        private TroopRules $troops,
        private CombatRules $combat,
    ) {}

    /**
     * Wirkung jetzt und auf der nächsten Stufe.
     *
     * @return list<array{label: string, now: string, next: ?string}>
     */
    public function effects(Building $building, int $level, int $next): array
    {
        $now = $this->effectsAt($building, $level) + $this->use($building, $level);
        $later = $next > $building->maxLevel() ? [] : $this->effectsAt($building, $next) + $this->use($building, $next);

        return array_map(
            fn (string $label): array => ['label' => $label, 'now' => $now[$label], 'next' => $later[$label] ?? null],
            array_keys($now),
        );
    }

    /** @return array<string, string> */
    private function use(Building $building, int $level): array
    {
        return $this->construction->population($building, $building->maxLevel()) === 0 ? []
            : ['Verbraucht Bevölkerung' => Format::number($this->construction->population($building, $level))];
    }

    /** @return array<string, string> Bezeichnung => Wert */
    private function effectsAt(Building $building, int $level): array
    {
        return match ($building) {
            Building::Headquarters => ['Bauzeit aller Gebäude' => Format::decimal(100 * config('game.construction.headquarters_factor') ** max(0, $level - 1)).' %'],
            Building::Woodcutter, Building::ClayPit, Building::IronMine => [$this->product($building)->label().' pro Stunde' => Format::number($this->economy->effectivePerHour($level))],
            Building::Storage => ['Platz je Rohstoff' => Format::number($this->economy->storageCapacity($level))],
            Building::Farm => ['Platz für Bevölkerung' => Format::number($this->troops->populationCapacity($level))],
            Building::Hideout => ['Geschützt je Rohstoff' => Format::number($this->combat->hidden($level))],
            Building::Wall => ['Verteidigung' => '+'.Format::decimal(100 * config('game.combat.wall_bonus') * $level).' %'],
            Building::Market => [
                'Händler' => Format::number($merchants = $level * config('game.market.merchants_per_level')),
                'Alle Händler zusammen tragen' => Format::number($merchants * config('game.market.capacity')),
            ],
            Building::Barracks, Building::Stable, Building::Workshop, Building::Residence => $this->training($building, $level),
        };
    }

    private function product(Building $mine): Resource
    {
        foreach (Resource::cases() as $resource) {
            if ($resource->producer() === $mine) {
                return $resource;
            }
        }

        throw new \LogicException("{$mine->value} liefert keinen Rohstoff.");
    }

    /** @return array<string, string> */
    private function training(Building $building, int $level): array
    {
        $times = [];
        foreach (Unit::cases() as $unit) {
            if ($unit->building() === $building) {
                $times["{$unit->label()} ausbilden"] = $level < $unit->requiredLevel()
                    ? "ab Stufe {$unit->requiredLevel()}"
                    : Format::duration($this->troops->trainingMs($unit, $level));
            }
        }

        return $times;
    }

    /**
     * @param  array<string, int>  $levels  vorhandene Stufen
     * @return list<array{building: Building, level: int, met: bool}>
     */
    public function requirements(Building $building, array $levels): array
    {
        $missing = $this->construction->missingRequirements($building, $levels);
        $requires = config("game.buildings.{$building->value}.requires");

        return array_map(
            fn (string $key, int $level): array => ['building' => Building::from($key), 'level' => $level, 'met' => ! isset($missing[$key])],
            array_keys($requires),
            $requires,
        );
    }

    /** @return list<array{building: Building, level: int}> Gebäude, die dieses hier voraussetzen */
    public function unlocks(Building $building): array
    {
        $unlocks = [];
        foreach (Building::cases() as $other) {
            $level = config("game.buildings.{$other->value}.requires")[$building->value] ?? null;
            if ($level !== null) {
                $unlocks[] = ['building' => $other, 'level' => $level];
            }
        }

        return $unlocks;
    }

    /**
     * Kosten und Bauzeit der kommenden Stufen beim jetzigen Hauptgebäude.
     *
     * @return list<array{level: int, cost: array<string, int>, duration: int}>
     */
    public function steps(Building $building, int $next, int $headquartersLevel): array
    {
        $steps = [];
        for ($level = $next; $level <= min($next + 4, $building->maxLevel()); $level++) {
            $steps[] = [
                'level' => $level,
                'cost' => $this->construction->cost($building, $level),
                'duration' => $this->construction->duration($building, $level, $headquartersLevel),
            ];
        }

        return $steps;
    }
}
