<?php

namespace App\Http\Requests\Report;

use App\Http\Requests\BaseRequest;

class GetProfitsReportRequest extends BaseRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * الافتراضي (§2.12): من أول الشهر الحالي حتى الآن.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'created_at_from' => 'nullable|date',
            'created_at_to' => 'nullable|date',
        ];
    }
}
