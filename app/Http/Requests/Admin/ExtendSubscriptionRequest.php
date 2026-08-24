<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ExtendSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'days_active' => 'required|integer|min:1|max:3650',
        ];
    }

    public function attributes(): array
    {
        return [
            'days_active' => 'عدد الأيام',
        ];
    }
}
