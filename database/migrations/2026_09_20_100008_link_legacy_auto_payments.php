<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * ربط الدفعات التلقائية القديمة بفواتيرها (§1 هجرة 08).
 *
 * قبل 2026-08-23 كانت الفاتورة المدفوعة تُنشئ دفعة بلا bill_id. بدون الربط يحسب
 * تعديل الفاتورة (§3.3) وحذفها (§3.4) الرصيد خطأً.
 *
 * لكل دفعة bill_id IS NULL نبحث عن فاتورة 'زبون خاص'/'مورد' ليس لها دفعة مربوطة،
 * بنفس store_id و contact_id و created_at و value = total_value.
 * الربط واحد-لواحد صارم: تُتجاهل الدفعة إن طابقت أكثر من فاتورة، وتُتجاهل الفاتورة
 * إن طابقتها أكثر من دفعة. PHP على دفعات (chunk) بدل UPDATE…JOIN لضمان ذلك.
 *
 * idempotent: الإعادة لا ترى إلا الدفعات غير المربوطة والفواتير بلا دفعة.
 */
return new class extends Migration
{
    private const CHUNK = 500;

    /** فرق مقبول بين قيمتين من نوع double */
    private const EPSILON = 0.0001;

    private const BILL_TYPES = ['زبون خاص', 'مورد'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        /** @var array<int, int[]> $billsByPayment payment_id => [bill_id, …] */
        $billsByPayment = [];
        /** @var array<int, int> $paymentCountByBill bill_id => عدد الدفعات المطابقة */
        $paymentCountByBill = [];

        DB::table('payments')
            ->whereNull('bill_id')
            ->whereNotNull('created_at')
            ->select(['id', 'contact_id', 'value', 'created_at', 'store_id'])
            ->chunkById(self::CHUNK, function ($payments) use (&$billsByPayment, &$paymentCountByBill) {
                $candidates = DB::table('bills')
                    ->whereIn('type', self::BILL_TYPES)
                    ->whereIn('contact_id', $payments->pluck('contact_id')->unique()->values()->all())
                    ->whereIn('created_at', $payments->pluck('created_at')->unique()->values()->all())
                    ->whereNotExists(function ($query) {
                        $query->select(DB::raw(1))
                            ->from('payments as linked')
                            ->whereColumn('linked.bill_id', 'bills.id');
                    })
                    ->select(['id', 'contact_id', 'total_value', 'created_at', 'store_id'])
                    ->get()
                    ->groupBy(fn ($bill) => $this->key($bill->store_id, $bill->contact_id, $bill->created_at));

                foreach ($payments as $payment) {
                    $sameKey = $candidates->get(
                        $this->key($payment->store_id, $payment->contact_id, $payment->created_at)
                    );
                    if ($sameKey === null) {
                        continue;
                    }

                    $matches = $sameKey
                        ->filter(fn ($bill) => abs((float) $bill->total_value - (float) $payment->value) < self::EPSILON)
                        ->pluck('id')
                        ->all();

                    if ($matches === []) {
                        continue;
                    }

                    $billsByPayment[$payment->id] = $matches;
                    foreach ($matches as $billId) {
                        $paymentCountByBill[$billId] = ($paymentCountByBill[$billId] ?? 0) + 1;
                    }
                }
            });

        $pairs = [];
        foreach ($billsByPayment as $paymentId => $billIds) {
            if (count($billIds) !== 1) {
                continue; // الدفعة تطابق أكثر من فاتورة — ملتبسة
            }
            $billId = $billIds[0];
            if ($paymentCountByBill[$billId] !== 1) {
                continue; // الفاتورة تطابقها أكثر من دفعة — ملتبسة
            }
            $pairs[$paymentId] = $billId;
        }

        foreach (array_chunk($pairs, self::CHUNK, true) as $chunk) {
            DB::transaction(function () use ($chunk) {
                foreach ($chunk as $paymentId => $billId) {
                    // الشرطان يحميان من ربط مزدوج إن تغيّرت البيانات أثناء التشغيل.
                    //
                    // فحص «الفاتورة مربوطة مسبقاً» استعلام مستقل عمداً: MySQL يرفض
                    // UPDATE على جدول مع subquery من الجدول نفسه (خطأ 1093)، بينما
                    // MariaDB يقبله — فكان الشكل السابق ينجح محلياً ويفشل على الإنتاج.
                    $billAlreadyLinked = DB::table('payments')
                        ->where('bill_id', $billId)
                        ->exists();

                    if ($billAlreadyLinked) {
                        continue;
                    }

                    DB::table('payments')
                        ->where('id', $paymentId)
                        ->whereNull('bill_id')
                        ->update(['bill_id' => $billId]);
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * لا شيء: لا يمكن تمييز ما ربطته هذه الهجرة عمّا ربطه التطبيق، والربط صحيح
     * في المخطط القديم أيضاً (payments.bill_id موجود منذ 2026-08-23).
     */
    public function down(): void
    {
        //
    }

    private function key($storeId, $contactId, $createdAt): string
    {
        return $storeId . '|' . $contactId . '|' . $createdAt;
    }
};
