<?php

namespace App\Enums;

/** Womit man eine Welt gewinnt. */
enum WorldGoal: string
{
    case Tribe = 'tribe';
    case Player = 'player';
    case Round = 'round';
    case None = 'none';

    public function label(): string
    {
        return match ($this) {
            self::Tribe => 'Stammesherrschaft',
            self::Player => 'Alleinherrschaft',
            self::Round => 'Zeitrunde',
            self::None => 'Kein Ziel',
        };
    }

    public function summary(): string
    {
        return match ($this) {
            self::Tribe => 'Ein Stamm hält lange genug einen großen Teil aller Spielerdörfer.',
            self::Player => 'Spezialrunde: Ein einzelner Spieler hält lange genug einen großen Teil aller Spielerdörfer.',
            self::Round => 'Nach Ablauf der Zeit gewinnt, wer die meisten Punkte hat.',
            self::None => 'Die Welt läuft endlos.',
        };
    }

    /** Muss jemand einen Anteil der Dörfer halten? */
    public function isDominance(): bool
    {
        return $this === self::Tribe || $this === self::Player;
    }
}
