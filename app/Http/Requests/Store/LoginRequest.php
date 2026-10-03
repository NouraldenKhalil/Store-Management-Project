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
            // اختيارية عمداً: إلزامُها كان يمنع دخول كل نسخة أقدم من 1.6
            // ويقفل حسابات عاملة. من يرسلها يخضع لقيد المنصّة، ومن لا
            // يرسلها يدخل كما كان قبل الميزة.
            'platform' => 'nullable|string|in:desktop,mobile',
        ];
    }
}
