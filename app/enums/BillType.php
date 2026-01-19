<?php

namespace App\enums;

enum BillType : string
{
    case SUPPLIER = 'مورد';
    case PUBLIC_CUSTOMER = 'زبون عام';
    case PRIVATE_CUSTOMER = 'زبون خاص';
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
