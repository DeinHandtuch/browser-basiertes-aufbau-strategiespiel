<?php

namespace App\Enums;

enum TribeRole: string
{
    case Leader = 'leader';
    case Officer = 'officer';
    case Member = 'member';

    public function label(): string
    {
        return match ($this) {
            self::Leader => 'Anführung',
            self::Officer => 'Rat',
            self::Member => 'Mitglied',
        };
    }

    /** Einladen, Mitglieder entfernen, Forum ordnen */
    public function canManage(): bool
    {
        return $this !== self::Member;
    }

    /** Rollen vergeben, Profil ändern, Stamm auflösen */
    public function canLead(): bool
    {
        return $this === self::Leader;
    }
}
