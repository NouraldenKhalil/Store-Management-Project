<?php

namespace App\Http\Requests\Bill;

use App\Http\Requests\BaseRequest;

/**
 * تعديل فاتورة (§2.2): السطور والتاريخ والملاحظة فقط.
 * type / contact_id / paid غير قابلة للتعديل — لا قواعد لها فتُهمل إن أُرسلت.
 * التحقق من كفاية المخزون يتم في BillRepository::update لأنه يعتمد على فرق الكميات.
 *
 * (UpdateBillRequest يبقى لمسار تعديل الملاحظة POST /bill/{bill}/note)
 */
class EditBillRequest extends BaseRequest
{
    use BillItemsRules;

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
        return array_merge([
            'created_at' => [
                'required',
                'date',
                'date_format:Y-m-d H:i:s',
            ],
            'note' => 'nullable|string|max:2000',
        ], $this->itemsRules(false));
    }
}
