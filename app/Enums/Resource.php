<?php

namespace App\Enums;

enum Resource: string
{
    case Wood = 'wood';
    case Clay = 'clay';
    case Iron = 'iron';

    public function label(): string
    {
        return match ($this) {
            self::Wood => 'Holz',
            self::Clay => 'Lehm',
            self::Iron => 'Eisen',
        };
    }

    /** Das Gebäude, das diesen Rohstoff liefert. */
    public function producer(): Building
    {
        return match ($this) {
            self::Wood => Building::Woodcutter,
            self::Clay => Building::ClayPit,
            self::Iron => Building::IronMine,
        };
    }
}
