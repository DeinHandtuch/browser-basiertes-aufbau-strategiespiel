<?php

namespace App\Enums;

/** Aktionen, die jeder Spieler auf eine eigene Taste legen kann. */
enum Hotkey: string
{
    case Previous = 'previous';
    case Next = 'next';
    case Map = 'map';
    case Village = 'village';
    case Ranking = 'ranking';
    case Troops = 'troops';
    case Simulator = 'simulator';

    public function label(): string
    {
        return match ($this) {
            self::Previous => 'Voriges Dorf',
            self::Next => 'Nächstes Dorf',
            self::Map => 'Karte',
            self::Village => 'Dorfansicht',
            self::Ranking => 'Rangliste',
            self::Troops => 'Truppen',
            self::Simulator => 'Simulator',
        };
    }

    /** Taste, solange der Spieler nichts anderes wählt. Pfeiltasten stehen als Pfeil. */
    public function default(): string
    {
        return match ($this) {
            self::Previous => '←',
            self::Next => '→',
            self::Map => 'm',
            self::Village => 'v',
            self::Ranking => 'r',
            self::Troops => 't',
            self::Simulator => 's',
        };
    }
}
