<?php

namespace App\Enums;

/** Was Spieler der Spielleitung melden können. Die Werte stehen auch in den Adressen. */
enum ReportSubject: string
{
    case Message = 'nachricht';
    case Post = 'beitrag';
    case Player = 'spieler';

    public function label(): string
    {
        return match ($this) {
            self::Message => 'Nachricht',
            self::Post => 'Forumsbeitrag',
            self::Player => 'Spieler',
        };
    }
}
