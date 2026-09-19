<?php

namespace App\Http\Resources;

use App\Traits\DateTimeTrait;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * الشكل الموحّد للمرتجع (مواصفات 1.3.0 §2.5) — يُستعمل في index/show وتفاصيل جهة الاتصال.
 * حمّل العلاقات عبر BillReturnRepository::resourceRelations().
 */
class BillReturnResource extends JsonResource
{
    use DateTimeTrait;
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'bill_id' => $this->bill_id,
            'contact_id' => $this->contact_id,
            'contact' => ContactResource::make($this->whenLoaded('contact')),
            'total_value' => (float) $this->total_value,
            'refund_method' => $this->refund_method,
            'note' => $this->note,
            'created_at' => $this->created_at !== null ? $this->getDateTime($this->created_at) : null,
            'items' => BillReturnItemResource::collection($this->whenLoaded('items')),
        ];
    }
}
