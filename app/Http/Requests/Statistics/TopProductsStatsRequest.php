<?php

namespace App\Http\Requests\Statistics;

class TopProductsStatsRequest extends StatsRangeRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'sort' => 'nullable|in:quantity,sales,profit',
            'limit' => 'nullable|integer|between:1,50',
        ]);
    }
}
