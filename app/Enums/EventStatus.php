<?php

namespace App\Enums;

enum EventStatus: string
{
    case Pending = 'pending';
    case Done = 'done';
    case Cancelled = 'cancelled';
    /** Mehrfach gescheitert, braucht einen Blick ins Log. */
    case Failed = 'failed';
}
