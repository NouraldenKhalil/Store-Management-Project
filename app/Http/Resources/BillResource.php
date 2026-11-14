<?php

namespace App\Http\Resources;

use App\Traits\DateTimeTrait;
use App\Repositories\ContactStatementRepository;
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
        // المدفوع والمتبقّي (§6 من مواصفات 1.9): `paid` تقول «هل دُفع شيء»،
        // وهذان يقولان كم — فيُعرف هل يُعرض زر «تسجيل دفعة».
        $paidValue = $this->paidValue();
        $data['paid_value'] = round($paidValue, 2);
        $data['remaining_value'] = round(
            ((float) $this->resource->total_value) - $paidValue,
            2
        );
        // الرصيد قبل الفاتورة وبعدها (§2.1 من مواصفات 2.0). null لفاتورة
        // بلا جهة اتصال — الزبون العام لا رصيد له.
        [$before, $after] = $this->balances();
        $data['balance_before'] = $before;
        $data['balance_after'] = $after;

        $data['contact'] = ContactResource::make($this->whenLoaded('contact'));
        $data['bill_items'] = BillItemResource::collection($this->whenLoaded('bill_items'));
        return $data;
    }

    /**
     * paid (§2.3) = يوجد دفعة مرتبطة بالفاتورة عبر payments.bill_id.
     * يُفضَّل تحميلها مسبقاً بـ withExists('payment') / loadExists('payment') لتفادي N+1؛
     * وإلا يُستعلَم عنها لكل فاتورة.
     */

    /**
     * [قبل, بعد] — أو [null, null] لفاتورة بلا جهة اتصال.
     *
     * «بعد» يُحسب من الحركات، و«قبل» بطرح أثر الفاتورة نفسها: مستندان في
     * الثانية نفسها يجعلان الترتيب غير معرَّف، والطرح يبقي الرقمين متسقين.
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

        $delta = ContactStatementRepository::billDelta(
            $this->resource->type,
            (float) $this->resource->total_value
        );

        // الفاتورة المدفوعة تُنشئ دفعة تلقائية بنفس التاريخ، و«بعد» يشملها
        // (أثرهما معاً صفر). طرح أثر الفاتورة وحدها كان يُظهر رصيداً سابقاً
        // خاطئاً بقيمة الفاتورة؛ فيُطرح أيضاً أثر دفعاتها في نفس اللحظة.
        // الدفعات اللاحقة على الفاتورة خارج «بعد» أصلاً فلا تُمسّ.
        $delta += $this->sameMomentPaymentsDelta();

        return [round($after - $delta, 2), $after];
    }

    /** أثر دفعات هذه الفاتورة المسجّلة في لحظة الفاتورة نفسها. */
    private function sameMomentPaymentsDelta(): float
    {
        $createdAt = (string) $this->resource->getRawOriginal('created_at');

        return (float) $this->resource->payments()
            ->where('created_at', $createdAt)
            ->get(['direction', 'value'])
            ->sum(fn ($p) => ContactStatementRepository::paymentDelta(
                $p->direction,
                (float) $p->value
            ));
    }

    /** مجموع الدفعات المرتبطة بهذه الفاتورة عبر `payments.bill_id`. */
    private function paidValue(): float
    {
        return (float) $this->resource->payments()->sum('value');
    }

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
