<?php

namespace App\enums;

enum BillStatus : string
{
    case PAID = 'تم الدفع';
    case NOT_PAID = 'لم يتم الدفع';
    case PARTIALLY_PAID = 'مدفوع جزئياً';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
