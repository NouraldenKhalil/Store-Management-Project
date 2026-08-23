<?php

namespace App\enums;

enum ContactType :string
{
    case CUSTOMER = 'زبون';
    case SUPPLIER = 'مورد';
    case BOTH = 'زبون ومورد';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
