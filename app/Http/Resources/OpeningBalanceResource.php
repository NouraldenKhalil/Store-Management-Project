<?php

namespace App\Http\Resources;

use App\Traits\DateTimeTrait;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OpeningBalanceResource extends JsonResource
{
    use DateTimeTrait;
    /**
     * Transform the resource into an array.
     *
     * الشكل ثابت حسب §2.8: {id, contact_id, value, note, created_at}
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'contact_id' => (int) $this->contact_id,
            'value' => (float) $this->value,
            'note' => $this->note,
            'created_at' => $this->created_at ? $this->getDateTime($this->created_at) : null,
        ];
    }
}
