<?php

namespace App\enums;

enum ExpenseKind : string
{
    case EXPENSE = 'مصروف';
    case WITHDRAWAL = 'سحب';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
