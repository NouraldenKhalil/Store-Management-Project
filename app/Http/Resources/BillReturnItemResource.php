<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * سطر المرتجع (مواصفات 1.3.0 §2.5).
 * `product` بالشكل الكامل لـ ProductResource (يتضمن id · name · unit) لأن ProductModel.fromJson
 * في التطبيق يتطلب quantity و price.
 */
class BillReturnItemResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'quantity' => (int) $this->quantity,
            'price' => (float) $this->price,
            'cost' => $this->cost !== null ? (float) $this->cost : null,
            'product' => ProductResource::make($this->whenLoaded('product')),
        ];
    }
}
