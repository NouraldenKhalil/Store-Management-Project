<?php

namespace App\Http\Requests\Store;

use App\Http\Requests\BaseRequest;
use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends BaseRequest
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
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => 'required|email|exists:stores,email',
            'password' => 'required|min:8',
            // المنصّة إلزامية منذ 1.6: النسخ القديمة لا ترسلها فتُرفض عمداً
            // وتُوجَّه إلى التحديث (§3).
            'platform' => 'required|string|in:desktop,mobile',
        ];
    }

    public function messages(): array
    {
        return [
            'platform.required' => 'يجب تحديث التطبيق للمتابعة',
            'platform.in' => 'يجب تحديث التطبيق للمتابعة',
            'platform.string' => 'يجب تحديث التطبيق للمتابعة',
        ];
    }
}
