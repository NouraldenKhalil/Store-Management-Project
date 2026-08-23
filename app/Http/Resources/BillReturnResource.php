<?php

namespace App\Http\Resources;

use App\Traits\DateTimeTrait;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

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
        $data = $this->resource->toArray($request);
        if (isset($data['created_at'])) {
            $data['created_at'] = $this->getDateTime($this->created_at);
        }
        if (isset($data['updated_at'])) {
            $data['updated_at'] = $this->getDateTime($this->updated_at);
        }
        $data['contact'] = ContactResource::make($this->whenLoaded('contact'));
        // الفاتورة تُحمَّل فقط في قائمة المرتجعات — داخل تفاصيل الفاتورة لا تُحمَّل تفادياً للتكرار
        $data['bill'] = BillResource::make($this->whenLoaded('bill'));
        $data['items'] = BillReturnItemResource::collection($this->whenLoaded('items'));
        return $data;
    }
}
