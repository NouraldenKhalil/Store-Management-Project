<?php

namespace App\Http\Resources;

use App\enums\ExpenseKind;
use App\Traits\DateTimeTrait;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExpenseResource extends JsonResource
{
    use DateTimeTrait;
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = $this->resource->toArray();
        // 'مصروف' أو 'سحب' — الصفوف القديمة كلها 'مصروف' (افتراضي العمود)
        $data['kind'] = $data['kind'] ?? ExpenseKind::EXPENSE->value;
        if (isset($data['created_at'])) {
            $data['created_at'] = $this->getDateTime($this->created_at);
        }
        if (isset($data['updated_at'])) {
            $data['updated_at'] = $this->getDateTime($this->updated_at);
        }
        return $data;
    }
}
