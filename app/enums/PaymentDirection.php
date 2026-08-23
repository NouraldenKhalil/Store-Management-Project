<?php

namespace App\enums;

enum PaymentDirection : string
{
    case IN = 'قبض';
    case OUT = 'دفع';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
