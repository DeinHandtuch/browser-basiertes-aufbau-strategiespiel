<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Active = 'active';
    case Done = 'done';
    case Cancelled = 'cancelled';
}
