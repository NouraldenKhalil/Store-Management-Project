<?php

namespace App\Http\Requests\Statistics;

class ProductCustomersStatsRequest extends StatsRangeRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'limit' => 'nullable|integer|between:1,50',
        ]);
    }
}
