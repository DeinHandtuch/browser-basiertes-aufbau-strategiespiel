<?php

namespace App\Enums;

enum ReportType: string
{
    case Attack = 'attack';
    case Spy = 'spy';
    /** Eigene Truppen haben ein fremdes Dorf verteidigt. */
    case Support = 'support';
}
