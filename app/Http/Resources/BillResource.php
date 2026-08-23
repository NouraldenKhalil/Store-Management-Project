<?php

namespace App\Http\Resources;

use App\Traits\DateTimeTrait;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BillResource extends JsonResource
{
    use DateTimeTrait;
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = $this->resource->toArray($request);
        if (isset($data['created_at'])) {
            $data['created_at'] = $this->getDateTime($this->created_at);
        }
        if (isset($data['updated_at'])) {
            $data['updated_at'] = $this->getDateTime($this->updated_at);
        }
        $data['contact'] = ContactResource::make($this->whenLoaded('contact'));
        $data['bill_items'] = BillItemResource::collection($this->whenLoaded('bill_items'));
        // المرتجعات والكميات المرتجعة تراكمياً (§3.5) — تظهر فقط في تفاصيل الفاتورة
        if ($this->resource->relationLoaded('returns')) {
            $data['returns'] = BillReturnResource::collection($this->resource->returns);
            $data['returned_quantities'] = $this->getReturnedQuantities();
        }
        return $data;
    }

    /**
     * خريطة { "<product_id>": الكمية المرتجعة تراكمياً } لتغذية شاشة المرتجع.
     * الإرجاع ككائن حتى تبقى الصيغة map في الـ JSON حتى لو كانت فارغة.
     */
    private function getReturnedQuantities(): object
    {
        $quantities = [];
        foreach ($this->resource->returns as $billReturn) {
            foreach ($billReturn->items as $item) {
                $product_id = (int) $item->product_id;
                $quantities[$product_id] = ($quantities[$product_id] ?? 0) + (int) $item->quantity;
            }
        }
        return (object) $quantities;
    }
}
