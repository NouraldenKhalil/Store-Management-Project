<?php

namespace App\enums;

enum ExpenseKind : string
{
    case EXPENSE = 'مصروف';
    case WITHDRAWAL = 'سحب';

    /// إيداع نقد في الصندوق بسبب مكتوب (§2 من مواصفات 1.9).
    /// دخلٌ للصندوق، ومستثنى من الأرباح: المال المودَع ليس مبيعاً.
    case DEPOSIT = 'إيداع';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
