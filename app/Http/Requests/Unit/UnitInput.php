<?php

namespace App\Http\Requests\Unit;

/**
 * تطبيع مدخلات وحدة القياس قبل التحقق: قصّ الفراغات، والرمز الفارغ → null.
 */
final class UnitInput
{
    public static function normalize(array $input): array
    {
        $out = [];

        if (array_key_exists('name', $input) && is_string($input['name'])) {
            $out['name'] = trim($input['name']);
        }

        if (array_key_exists('symbol', $input)) {
            $symbol = is_string($input['symbol']) ? trim($input['symbol']) : $input['symbol'];
            $out['symbol'] = ($symbol === '' ? null : $symbol);
        }

        return $out;
    }
}
