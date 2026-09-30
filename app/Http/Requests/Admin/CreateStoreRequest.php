<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * ملاحظة: لا يرث BaseRequest عمداً — هذا نموذج ويب، وأخطاء التحقق
 * يجب أن ترجع كـ redirect مع الأخطاء لا كـ JSON.
 */
class CreateStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:stores,email',
            'owner_name' => 'required|string|max:255',
            'phone_number' => 'required|string|max:30',
            'days_active' => 'required|integer|min:1|max:3650',
            'allowed_platforms' => 'required|in:both,desktop,mobile',
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'اسم المتجر',
            'email' => 'البريد الإلكتروني',
            'owner_name' => 'اسم المالك',
            'phone_number' => 'رقم الهاتف',
            'days_active' => 'مدة الاشتراك',
            'allowed_platforms' => 'المنصّات المسموحة',
        ];
    }
}
