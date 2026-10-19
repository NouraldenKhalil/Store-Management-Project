<?php

namespace App\Repositories;

use App\enums\BillType;
use App\enums\PaymentDirection;
use App\Models\Contact;
use Illuminate\Support\Facades\DB;

/**
 * كشف حساب جهة اتصال (§8 من مواصفات 1.9).
 *
 * `contacts.debts_value` مجموع جارٍ مخزَّن يُحدَّث تزايدياً، فلا يحمل تاريخاً
 * ولا تفصيلاً. الكشف يعيد بناء الحركات من مصادرها الأربعة بنفس إشارات
 * `update_debts_value` حرفياً، فيصل الرصيد المتدرّج في نهاية المدى إلى
 * `debts_value` نفسه.
 *
 * **اصطلاح الإشارة (§0.1 من مواصفات 1.3):** موجب = له (نحن مدينون له)،
 * سالب = عليه (هو مدين لنا).
 *
 * | المصدر | الأثر |
 * |---|---|
 * | رصيد افتتاحي | `+value` |
 * | فاتورة مورد | `+total_value` |
 * | فاتورة زبون | `−total_value` |
 * | دفعة قبض | `+value` |
 * | دفعة دفع | `−value` |
 * | مرتجع على فاتورة مورد | `−total_value` |
 * | مرتجع غير ذلك | `+total_value` |
 */
class ContactStatementRepository
{
    /**
     * @param  string  $type  `all` | `bills` | `payments`
     * @return array{opening_balance: float, entries: array<int, array<string, mixed>>, closing_balance: float}
     */
    public function build(
        Contact $contact,
        ?string $from,
        ?string $to,
        string $type = 'all'
    ): array {
        $movements = $this->movements($contact, $type);

        // الرصيد الافتتاحي: كل ما وقع قبل بداية المدى تماماً.
        $opening = 0.0;
        $entries = [];

        foreach ($movements as $movement) {
            if ($from !== null && $movement['date'] < $from) {
                $opening += $movement['amount'];
                continue;
            }
            if ($to !== null && $movement['date'] > $to) {
                continue;
            }
            $entries[] = $movement;
        }

        $balance = $opening;
        foreach ($entries as $index => $entry) {
            $balance += $entry['amount'];
            $entries[$index]['debit'] = $entry['amount'] < 0
                ? round(-$entry['amount'], 2)
                : 0.0;
            $entries[$index]['credit'] = $entry['amount'] > 0
                ? round($entry['amount'], 2)
                : 0.0;
            $entries[$index]['balance'] = round($balance, 2);
            unset($entries[$index]['amount']);
        }

        return [
            'opening_balance' => round($opening, 2),
            'entries' => array_values($entries),
            'closing_balance' => round($balance, 2),
        ];
    }


    /**
     * رصيد جهة الاتصال شاملاً كل حركة تاريخها `<= $at` (§2.1 من مواصفات 2.0).
     *
     * يُستعمل لطباعة «الرصيد الحالي» على الفاتورة أو الإيصال. أما «الرصيد
     * السابق» فيُشتقّ بطرح أثر المستند نفسه، لا باستعلام ثانٍ بتاريخ أقدم
     * بلحظة: مستندان في الثانية نفسها يجعلان ترتيبهما غير معرَّف، والطرح
     * يعطي رقمين متسقين دائماً مهما كان الترتيب.
     */
    public function balanceUpTo(Contact $contact, string $at): float
    {
        $total = 0.0;
        foreach ($this->movements($contact, 'all') as $movement) {
            if ($movement['date'] <= $at) {
                $total += $movement['amount'];
            }
        }

        return round($total, 2);
    }

    /** أثر فاتورة على الرصيد — نفس إشارة `BillRepository`. */
    public static function billDelta(string $type, float $totalValue): float
    {
        return $type === BillType::SUPPLIER->value ? $totalValue : -$totalValue;
    }

    /** أثر دفعة على الرصيد — نفس إشارة `PaymentRepository`. */
    public static function paymentDelta(string $direction, float $value): float
    {
        return $direction === PaymentDirection::IN->value ? $value : -$value;
    }

    /**
     * كل حركات جهة الاتصال مرتّبة تصاعدياً بالتاريخ.
     *
     * تُقرأ بـ`DB::table` لا بالموديلات: الكشف قراءة محضة، والمصادر الأربعة
     * تُدمج في قائمة واحدة فلا حاجة لعلاقات ولا لنطاقات.
     */
    private function movements(Contact $contact, string $type): array
    {
        $rows = [];

        if ($type === 'all' || $type === 'bills') {
            $rows = array_merge(
                $rows,
                $this->openingBalances($contact),
                $this->bills($contact),
                $this->returns($contact)
            );
        }

        if ($type === 'all' || $type === 'payments') {
            $rows = array_merge($rows, $this->payments($contact));
        }

        usort($rows, static function (array $a, array $b) {
            return $a['date'] <=> $b['date'] ?: $a['ref'] <=> $b['ref'];
        });

        return $rows;
    }

    private function openingBalances(Contact $contact): array
    {
        return DB::table('opening_balances')
            ->where('contact_id', $contact->id)
            ->orderBy('created_at')
            ->get(['id', 'value', 'note', 'created_at'])
            ->map(static fn ($row) => [
                'date' => (string) $row->created_at,
                'kind' => 'رصيد افتتاحي',
                'ref' => (int) $row->id,
                'description' => $row->note ?: 'رصيد سابق',
                'amount' => (float) $row->value,
            ])
            ->all();
    }

    private function bills(Contact $contact): array
    {
        return DB::table('bills')
            ->where('contact_id', $contact->id)
            ->orderBy('created_at')
            ->get(['id', 'type', 'total_value', 'note', 'created_at'])
            ->map(static function ($row) {
                $isSupplier = $row->type === BillType::SUPPLIER->value;

                return [
                    'date' => (string) $row->created_at,
                    'kind' => 'فاتورة',
                    'ref' => (int) $row->id,
                    'description' => $row->note ?: $row->type,
                    'amount' => $isSupplier
                        ? (float) $row->total_value
                        : -((float) $row->total_value),
                ];
            })
            ->all();
    }

    private function payments(Contact $contact): array
    {
        return DB::table('payments')
            ->where('contact_id', $contact->id)
            ->orderBy('created_at')
            ->get(['id', 'direction', 'value', 'note', 'created_at'])
            ->map(static function ($row) {
                $isIn = $row->direction === PaymentDirection::IN->value;

                return [
                    'date' => (string) $row->created_at,
                    'kind' => 'دفعة',
                    'ref' => (int) $row->id,
                    'description' => $row->note ?: $row->direction,
                    'amount' => $isIn ? (float) $row->value : -((float) $row->value),
                ];
            })
            ->all();
    }

    private function returns(Contact $contact): array
    {
        return DB::table('bill_returns')
            ->leftJoin('bills', 'bill_returns.bill_id', '=', 'bills.id')
            ->where('bill_returns.contact_id', $contact->id)
            ->orderBy('bill_returns.created_at')
            ->get([
                'bill_returns.id',
                'bill_returns.total_value',
                'bill_returns.note',
                'bill_returns.created_at',
                'bills.type as bill_type',
            ])
            ->map(static function ($row) {
                // مرتجع على فاتورة مورد يعكس أثرها، وغيره يزيد رصيد الزبون.
                $isSupplier = $row->bill_type === BillType::SUPPLIER->value;

                return [
                    'date' => (string) $row->created_at,
                    'kind' => 'مرتجع',
                    'ref' => (int) $row->id,
                    'description' => $row->note ?: 'مرتجع',
                    'amount' => $isSupplier
                        ? -((float) $row->total_value)
                        : (float) $row->total_value,
                ];
            })
            ->all();
    }
}
