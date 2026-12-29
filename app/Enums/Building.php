<?php

namespace App\Enums;

/** Die Werte stimmen mit den Schlüsseln in config/game/buildings.php überein. */
enum Building: string
{
    case Headquarters = 'headquarters';
    case Woodcutter = 'woodcutter';
    case ClayPit = 'clay_pit';
    case IronMine = 'iron_mine';
    case Storage = 'storage';
    case Farm = 'farm';
    case Hideout = 'hideout';
    case Barracks = 'barracks';
    case Wall = 'wall';
    case Market = 'market';
    case Stable = 'stable';
    case Workshop = 'workshop';
    case Residence = 'residence';

    public function label(): string
    {
        return config("game.buildings.{$this->value}.name");
    }

    public function description(): string
    {
        return config("game.buildings.{$this->value}.description");
    }

    public function startLevel(): int
    {
        return config("game.buildings.{$this->value}.start");
    }

    public function maxLevel(): int
    {
        return config("game.buildings.{$this->value}.max");
    }

    /** Ob hier Truppen ausgebildet werden. */
    public function trainsUnits(): bool
    {
        return in_array($this->value, array_column(config('game.units'), 'building'), true);
    }
}
