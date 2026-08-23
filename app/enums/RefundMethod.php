<?php

namespace App\enums;

enum RefundMethod : string
{
    case BALANCE = 'رصيد';
    case CASH = 'نقدي';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
