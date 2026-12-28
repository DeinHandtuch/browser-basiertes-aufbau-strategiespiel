<?php

namespace App\Enums;

enum MovementType: string
{
    case Attack = 'attack';
    case Spy = 'spy';
    case Support = 'support';
    case Return = 'return';

    public function label(): string
    {
        return match ($this) {
            self::Attack => 'Angriff',
            self::Spy => 'Spionage',
            self::Support => 'Unterstützung',
            self::Return => 'Rückkehr',
        };
    }

    public function isHostile(): bool
    {
        return $this === self::Attack || $this === self::Spy;
    }
}
