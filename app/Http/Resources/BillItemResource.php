<?php

namespace App\Http\Resources;

use App\Traits\DateTimeTrait;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BillItemResource extends JsonResource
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
        // §2.3: الحسم (مبلغ لكامل السطر، افتراضي 0) وتكلفة الوحدة لحظة البيع (null إن لم تُعرف)
        $data['discount'] = (float) ($this->resource->discount ?? 0);
        $data['cost'] = $this->resource->cost !== null ? (float) $this->resource->cost : null;
        $data['product'] = ProductResource::make($this->whenLoaded('product'));
        if (isset($data['created_at'])) {
            $data['created_at'] = $this->getDateTime($this->created_at);
        }
        if (isset($data['updated_at'])) {
            $data['updated_at'] = $this->getDateTime($this->updated_at);
        }
        return $data;
    }
}
