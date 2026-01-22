<?php

namespace App\Http\Resources;

use App\Models\Category;
use App\Traits\DateTimeTrait;
use App\Traits\ImageTrait;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    use ImageTrait;
    use DateTimeTrait;
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = $this->resource->toArray($request);
        if (isset($data['image'])) {
            $data['image'] = $this->getImageUrlFromPath($data['image']);
        }
        if (isset($data['created_at'])) {
            $data['created_at'] = $this->getDateTime($this->created_at);
        }
        if (isset($data['updated_at'])) {
            $data['updated_at'] = $this->getDateTime($this->updated_at);
        }
        $data['category'] = CategoryResource::make($this->whenLoaded('category'));
        $data['unit'] = UnitResource::make($this->whenLoaded('unit'));

        return $data;
    }
}
