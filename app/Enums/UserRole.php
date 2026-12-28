<?php

namespace App\Enums;

enum UserRole: string
{
    case Player = 'player';
    case Moderator = 'moderator';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Player => 'Spieler',
            self::Moderator => 'Moderation',
            self::Admin => 'Admin',
        };
    }

    /** Höherer Rang darf alles, was ein niedrigerer darf. */
    public function rank(): int
    {
        return match ($this) {
            self::Player => 0,
            self::Moderator => 1,
            self::Admin => 2,
        };
    }
}
