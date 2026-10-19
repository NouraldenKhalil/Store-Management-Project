<?php

namespace App\Http\Resources;

use App\Repositories\ContactStatementRepository;
use App\Traits\DateTimeTrait;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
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
        $data['contact'] = ContactResource::make($this->whenLoaded('contact'));
        if (isset($data['created_at'])) {
            $data['created_at'] = $this->getDateTime($this->created_at);
        }
        if (isset($data['updated_at'])) {
            $data['updated_at'] = $this->getDateTime($this->updated_at);
        }
        // الرصيد قبل الدفعة وبعدها (§3 من مواصفات 2.0) — إيصال الدفعة غرضه
        // إثبات أثرها على الرصيد، فيظهران فيه دائماً.
        [$before, $after] = $this->balances();
        $data['balance_before'] = $before;
        $data['balance_after'] = $after;

        return $data;
    }

    /**
     * [قبل, بعد] — أو [null, null] لدفعة بلا جهة اتصال.
     *
     * @return array{0: float|null, 1: float|null}
     */
    private function balances(): array
    {
        $contact = $this->resource->contact;
        if ($contact === null) {
            return [null, null];
        }

        $after = app(ContactStatementRepository::class)->balanceUpTo(
            $contact,
            (string) $this->resource->created_at
        );

        $delta = ContactStatementRepository::paymentDelta(
            $this->resource->direction,
            (float) $this->resource->value
        );

        return [round($after - $delta, 2), $after];
    }
}
