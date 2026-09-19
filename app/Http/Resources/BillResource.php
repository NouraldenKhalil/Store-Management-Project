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
        // مفاتيح داخلية لا تظهر في العقد: عمود withExists، والعلاقات التي تُمثَّل بحقل paid،
        // والمرتجعات القديمة (§2.3: returns / returned_quantities حُذفت)
        unset($data['payment_exists'], $data['payment'], $data['returns']);

        if (isset($data['created_at'])) {
            $data['created_at'] = $this->getDateTime($this->created_at);
        }
        if (isset($data['updated_at'])) {
            $data['updated_at'] = $this->getDateTime($this->updated_at);
        }
        $data['paid'] = $this->isPaid();
        $data['contact'] = ContactResource::make($this->whenLoaded('contact'));
        $data['bill_items'] = BillItemResource::collection($this->whenLoaded('bill_items'));
        return $data;
    }

    /**
     * paid (§2.3) = يوجد دفعة مرتبطة بالفاتورة عبر payments.bill_id.
     * يُفضَّل تحميلها مسبقاً بـ withExists('payment') / loadExists('payment') لتفادي N+1؛
     * وإلا يُستعلَم عنها لكل فاتورة.
     */
    private function isPaid(): bool
    {
        $attributes = $this->resource->getAttributes();
        if (array_key_exists('payment_exists', $attributes)) {
            return (bool) $attributes['payment_exists'];
        }
        if ($this->resource->relationLoaded('payment')) {
            return $this->resource->getRelation('payment') !== null;
        }
        return $this->resource->payment()->exists();
    }
}
