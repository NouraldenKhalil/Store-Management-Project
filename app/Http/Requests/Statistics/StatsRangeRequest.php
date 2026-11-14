<?php

namespace App\Http\Requests\Statistics;

use App\Http\Requests\BaseRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/**
 * أساس طلبات الإحصائيات (/api/stats/*): فترة إلزامية [from, to] بصيغة Y-m-d
 * (شاملة؛ to = نهاية ذلك اليوم)، وتجميع اختياري day|week|month (الافتراضي day).
 *
 * التجميع اليومي محدود بـ 366 يوماً (شاملة الطرفين) حتى لا تنتفخ السلاسل.
 */
class StatsRangeRequest extends BaseRequest
{
    public const MAX_DAY_RANGE = 366;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from' => 'required|date_format:Y-m-d',
            'to' => 'required|date_format:Y-m-d|after_or_equal:from',
            'group' => 'nullable|in:day,week,month',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'to.after_or_equal' => 'تاريخ النهاية يجب أن يكون بعد تاريخ البداية أو مساوياً له',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->hasAny(['from', 'to', 'group'])) {
                return;
            }
            if (($this->input('group') ?: 'day') !== 'day') {
                return;
            }
            $days = Carbon::parse($this->input('from'))->diffInDays(Carbon::parse($this->input('to'))) + 1;
            if ($days > self::MAX_DAY_RANGE) {
                $validator->errors()->add(
                    'to',
                    'لا يمكن أن تتجاوز الفترة ' . self::MAX_DAY_RANGE . ' يوماً عند التجميع اليومي'
                );
            }
        });
    }

    /**
     * القيم المتحقَّق منها مع التجميع الافتراضي.
     *
     * @return array<string, mixed>
     */
    public function validated($key = null, $default = null)
    {
        $data = parent::validated($key, $default);
        if ($key === null && is_array($data)) {
            $data['group'] = $data['group'] ?? 'day';
        }
        return $data;
    }

    /**
     * يحوّل "1,2,3" إلى مصفوفة أعداد قبل التحقق (يقبل أيضاً ids[]=1&ids[]=2).
     */
    protected function explodeIdList(string $field): void
    {
        $value = $this->input($field);
        if (is_string($value)) {
            $parts = array_values(array_filter(
                array_map('trim', explode(',', $value)),
                fn ($part) => $part !== ''
            ));
            $this->merge([$field => $parts]);
        }
    }
}
