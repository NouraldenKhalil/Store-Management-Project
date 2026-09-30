<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * تعديل منصّات الدخول المسموحة لمتجر (§5.3 من مواصفات 1.6).
 *
 * ملاحظة: لا يرث BaseRequest عمداً — هذا نموذج ويب، وأخطاء التحقق
 * يجب أن ترجع كـ redirect مع الأخطاء لا كـ JSON.
 */
class UpdatePlatformRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'allowed_platforms' => 'required|in:both,desktop,mobile',
        ];
    }

    public function attributes(): array
    {
        return [
            'allowed_platforms' => 'المنصّات المسموحة',
        ];
    }
}
