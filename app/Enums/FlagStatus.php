<?php

namespace App\Enums;

enum FlagStatus: string
{
    case Open = 'open';
    case Harmless = 'harmless';
    case Confirmed = 'confirmed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Offen',
            self::Harmless => 'Unbedenklich',
            self::Confirmed => 'Bestätigt',
        };
    }
}
