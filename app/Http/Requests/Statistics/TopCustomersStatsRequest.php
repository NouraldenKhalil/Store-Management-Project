<?php

namespace App\Http\Requests\Statistics;

class TopCustomersStatsRequest extends StatsRangeRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'sort' => 'nullable|in:sales,profit,bills',
            'limit' => 'nullable|integer|between:1,50',
        ]);
    }
}
