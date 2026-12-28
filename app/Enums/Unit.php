<?php

namespace App\Enums;

/** Die Werte stimmen mit den Schlüsseln in config/game/units.php überein. */
enum Unit: string
{
    case Spearman = 'spearman';
    case Axeman = 'axeman';
    case Shieldbearer = 'shieldbearer';
    case Scout = 'scout';
    case Rider = 'rider';
    case Ram = 'ram';
    case Governor = 'governor';

    public function label(): string
    {
        return $this->stat('name');
    }

    /** Hier wird die Einheit ausgebildet. */
    public function building(): Building
    {
        return Building::from($this->stat('building'));
    }

    /** Ab dieser Stufe des Gebäudes. */
    public function requiredLevel(): int
    {
        return $this->stat('level');
    }

    public function population(): int
    {
        return $this->stat('population');
    }

    public function stat(string $key): mixed
    {
        return config("game.units.{$this->value}.{$key}");
    }
}
