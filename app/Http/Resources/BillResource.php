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
        return $data;
    }
}
