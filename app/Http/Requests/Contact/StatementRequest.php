<?php

namespace App\Http\Requests\Contact;

use App\Http\Requests\BaseRequest;
use Illuminate\Validation\Rule;

/** كشف حساب جهة اتصال (§8.1 من مواصفات 1.9). */
class StatementRequest extends BaseRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'created_at_from' => 'nullable|date',
            'created_at_to' => 'nullable|date',
            'type' => ['nullable', Rule::in(['all', 'bills', 'payments'])],
        ];
    }
}
