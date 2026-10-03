<?php

namespace App\Repositories;

use App\enums\BillType;
use App\enums\ExpenseKind;
use App\enums\PaymentDirection;
use App\enums\RefundMethod;
use App\Traits\DateTimeTrait;
use Illuminate\Support\Facades\DB;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * معادلة الصندوق (§4.1 من مواصفات 2026-08-23، معدّلة بـ §2.7 من مواصفات 1.3.0):
 *
 * cash_in  = Σ payments(direction='قبض').value
 *          + Σ bills(type='زبون عام').total_value
 *          + Σ bill_returns(refund_method='نقدي' AND bill.type='مورد').total_value
 *
 * cash_out = Σ payments(direction='دفع').value
 *          + Σ bill_returns(refund_method='نقدي' AND bill.type IN ('زبون عام','زبون خاص')).total_value
 *
 * expenses_total    = Σ expenses(kind='مصروف').value
 * withdrawals_total = Σ expenses(kind='سحب').value     — السحب خروج من الصندوق وليس مصروفاً
 *
 * opening_balance = رصيد الصندوق التراكمي قبل created_at_from (strictly <)
 * net             = cash_in − cash_out − expenses_total − withdrawals_total   (داخل الفترة)
 * balance         = الرصيد التراكمي من البداية حتى created_at_to (يتجاهل created_at_from)
 *                 = opening_balance + net   عندما from ≤ to
 *
 * sales_total = Σ bills(type != 'مورد').total_value داخل الفترة — للعرض فقط، خارج المعادلة.
 *
 * لا ازدواج حساب: فواتير 'زبون خاص' و'مورد' المدفوعة تُنشئ سجل payments فتُحتسب من هناك،
 * وفاتورة 'زبون عام' لا تُنشئ دفعة أبداً فتُحتسب من جدول bills. لا تقاطع بين المصدرين.
 *
 * المرتجعات: فقط المرتجعات القديمة النقدية (مرتبطة بفاتورة) تمسّ الصندوق. المرتجع المستقل
 * الجديد (bill_id = NULL، refund_method = 'رصيد') لا يمسّه أبداً — راجع cashReturnsQuery().
 */
class CashBoxRepository
{
    use DateTimeTrait;

    /**
     * @param  string|null  $since  نقطة بداية التراكم: لحظة آخر إغلاق، أو
     *   null فمن البداية. الرصيد مالٌ في الصندوق لا صافي فترة، فلا يُصفَّر
     *   بتحريك بداية العرض وحدها — الإغلاق يقصّ التراكم نفسه (§1.2).
     */
    public function getCashBoxData(
        string $created_at_from,
        string $created_at_to,
        ?string $since = null
    ): array {
        $period_cash_in = $this->cashIn($created_at_from, $created_at_to);
        $period_cash_out = $this->cashOut($created_at_from, $created_at_to);
        $period_expenses = $this->expensesSum(ExpenseKind::EXPENSE->value, $created_at_from, $created_at_to);
        $period_withdrawals = $this->expensesSum(ExpenseKind::WITHDRAWAL->value, $created_at_from, $created_at_to);
        $period_deposits = $this->expensesSum(ExpenseKind::DEPOSIT->value, $created_at_from, $created_at_to);
        $period_net = $period_cash_in - $period_cash_out - $period_expenses - $period_withdrawals;

        // الرصيد الافتتاحي: ما وقع بين نقطة التراكم وبداية الفترة (strictly <)
        $opening_balance = $this->cumulativeBalance($created_at_from, '<', $since);

        // الرصيد تراكمي من البداية حتى created_at_to (يتجاهل created_at_from).
        // عندما from ≤ to: (< from) ∪ [from, to] = (≤ to) بالضبط، فنشتقّه من الافتتاحي + صافي الفترة
        // ليبقى الرصيد الافتتاحي + الحركات = الرصيد الختامي متطابقاً في الواجهة وتقرير الـ PDF.
        $balance = $created_at_from <= $created_at_to
            ? $opening_balance + $period_net
            : $this->cumulativeBalance($created_at_to, '<=', $since);

        return [
            'opening_balance' => round($opening_balance, 2),
            'balance' => round($balance, 2),
            'period' => [
                'cash_in' => round($period_cash_in, 2),
                'cash_out' => round($period_cash_out, 2),
                'expenses_total' => round($period_expenses, 2),
                'withdrawals_total' => round($period_withdrawals, 2),
                'deposits_total' => round($period_deposits, 2),
                'net' => round($period_net, 2),
                'sales_total' => round($this->salesSum($created_at_from, $created_at_to), 2),
            ],
            'transactions' => $this->getTransactions($created_at_from, $created_at_to),
        ];
    }

    /* ------------------------------ المجاميع ------------------------------ */

    /**
     * رصيد الصندوق التراكمي من البداية حتى $to — المقارنة '<=' (شاملة) أو '<' (قبله تماماً).
     */
    private function cumulativeBalance(string $to, string $to_operator, ?string $since = null): float
    {
        return $this->cashIn($since, $to, $to_operator)
            - $this->cashOut($since, $to, $to_operator)
            - $this->expensesSum(ExpenseKind::EXPENSE->value, $since, $to, $to_operator)
            - $this->expensesSum(ExpenseKind::WITHDRAWAL->value, $since, $to, $to_operator);
    }

    private function cashIn(?string $from, string $to, string $to_operator = '<='): float
    {
        return $this->paymentsSum(PaymentDirection::IN->value, $from, $to, $to_operator)
            + $this->publicCustomerBillsSum($from, $to, $to_operator)
            + $this->cashReturnsSum([BillType::SUPPLIER->value], $from, $to, $to_operator)
            // الإيداع (§2 من مواصفات 1.9): دخلٌ للصندوق بسبب مكتوب. وُضع
            // هنا لا في getCashBoxData فيسري على الفترة والرصيد التراكمي
            // معاً بلا تكرار المنطق.
            + $this->expensesSum(ExpenseKind::DEPOSIT->value, $from, $to, $to_operator);
    }

    private function cashOut(?string $from, string $to, string $to_operator = '<='): float
    {
        return $this->paymentsSum(PaymentDirection::OUT->value, $from, $to, $to_operator)
            + $this->cashReturnsSum(
                [BillType::PUBLIC_CUSTOMER->value, BillType::PRIVATE_CUSTOMER->value],
                $from,
                $to,
                $to_operator
            );
    }

    private function paymentsSum(string $direction, ?string $from, string $to, string $to_operator): float
    {
        $query = DB::table('payments')
            ->where('store_id', $this->storeId())
            ->where('direction', $direction);
        $this->applyPeriod($query, 'created_at', $from, $to, $to_operator);

        return (float) $query->sum('value');
    }

    /**
     * فواتير الزبون العام فقط — هي الوحيدة التي لا تُنشئ سجل دفعة،
     * لذلك تُحتسب من جدول الفواتير مباشرة دون ازدواج.
     */
    private function publicCustomerBillsSum(?string $from, string $to, string $to_operator): float
    {
        $query = DB::table('bills')
            ->where('store_id', $this->storeId())
            ->where('type', BillType::PUBLIC_CUSTOMER->value);
        $this->applyPeriod($query, 'created_at', $from, $to, $to_operator);

        return (float) $query->sum('total_value');
    }

    private function cashReturnsSum(array $bill_types, ?string $from, string $to, string $to_operator): float
    {
        $query = $this->cashReturnsQuery()->whereIn('bills.type', $bill_types);
        $this->applyPeriod($query, 'bill_returns.created_at', $from, $to, $to_operator);

        return (float) $query->sum('bill_returns.total_value');
    }

    /**
     * مجموع المبيعات داخل الفترة — للعرض فقط، لا يدخل في أي معادلة أخرى.
     */
    private function salesSum(string $from, string $to): float
    {
        $query = DB::table('bills')
            ->where('store_id', $this->storeId())
            ->where('type', '!=', BillType::SUPPLIER->value);
        $this->applyPeriod($query, 'created_at', $from, $to);

        return (float) $query->sum('total_value');
    }

    /**
     * مجموع حركات الخروج اليدوية من نوع واحد: 'مصروف' أو 'سحب'.
     */
    private function expensesSum(string $kind, ?string $from, string $to, string $to_operator = '<='): float
    {
        $query = DB::table('expenses')
            ->where('store_id', $this->storeId())
            ->where('kind', $kind);
        $this->applyPeriod($query, 'created_at', $from, $to, $to_operator);

        return (float) $query->sum('value');
    }

    /* ------------------------------ الحركات ------------------------------ */

    private function getTransactions(string $from, string $to): array
    {
        $transactions = array_merge(
            $this->paymentTransactions($from, $to),
            $this->billTransactions($from, $to),
            $this->expenseTransactions($from, $to),
            $this->billReturnTransactions($from, $to)
        );

        // صيغة التاريخ Y-m-d H:i:s مرتبة أبجدياً = مرتبة زمنياً
        usort($transactions, function ($first, $second) {
            return strcmp($second['created_at'], $first['created_at']);
        });

        return $transactions;
    }

    private function paymentTransactions(string $from, string $to): array
    {
        $query = DB::table('payments')
            ->leftJoin('contacts', 'contacts.id', '=', 'payments.contact_id')
            ->where('payments.store_id', $this->storeId())
            ->select([
                'payments.id',
                'payments.value',
                'payments.direction',
                'payments.created_at',
                'contacts.name as contact_name',
            ]);
        $this->applyPeriod($query, 'payments.created_at', $from, $to);

        $transactions = [];
        foreach ($query->get() as $payment) {
            $is_in = $payment->direction == PaymentDirection::IN->value;
            $transactions[] = [
                'id' => (int) $payment->id,
                'reference_type' => 'payment',
                'type' => $payment->direction,
                'description' => trim(($is_in ? 'دفعة من ' : 'دفعة إلى ') . ($payment->contact_name ?? '')),
                'value' => round((float) $payment->value, 2),
                'sign' => $is_in ? 'in' : 'out',
                'created_at' => $this->getDateTime($payment->created_at),
            ];
        }

        return $transactions;
    }

    private function billTransactions(string $from, string $to): array
    {
        $query = DB::table('bills')
            ->where('store_id', $this->storeId())
            ->where('type', BillType::PUBLIC_CUSTOMER->value)
            ->select(['id', 'total_value', 'created_at']);
        $this->applyPeriod($query, 'created_at', $from, $to);

        $transactions = [];
        foreach ($query->get() as $bill) {
            $transactions[] = [
                'id' => (int) $bill->id,
                'reference_type' => 'bill',
                'type' => 'مبيع نقدي',
                'description' => 'فاتورة زبون عام رقم ' . $bill->id,
                'value' => round((float) $bill->total_value, 2),
                'sign' => 'in',
                'created_at' => $this->getDateTime($bill->created_at),
            ];
        }

        return $transactions;
    }

    /**
     * المصاريف والسحوبات: reference_type = 'expense' دائماً، و type = قيمة kind ('مصروف' أو 'سحب').
     */
    private function expenseTransactions(string $from, string $to): array
    {
        $query = DB::table('expenses')
            ->where('store_id', $this->storeId())
            ->select(['id', 'value', 'note', 'kind', 'created_at']);
        $this->applyPeriod($query, 'created_at', $from, $to);

        $transactions = [];
        foreach ($query->get() as $expense) {
            $kind = !empty($expense->kind) ? $expense->kind : ExpenseKind::EXPENSE->value;
            $transactions[] = [
                'id' => (int) $expense->id,
                'reference_type' => 'expense',
                'type' => $kind,
                'description' => !empty($expense->note) ? $expense->note : $kind,
                'value' => round((float) $expense->value, 2),
                'sign' => 'out',
                'created_at' => $this->getDateTime($expense->created_at),
            ];
        }

        return $transactions;
    }

    private function billReturnTransactions(string $from, string $to): array
    {
        $query = $this->cashReturnsQuery()
            ->leftJoin('contacts', 'contacts.id', '=', 'bill_returns.contact_id')
            ->select([
                'bill_returns.id',
                'bill_returns.bill_id',
                'bill_returns.total_value',
                'bill_returns.created_at',
                'bills.type as bill_type',
                'contacts.name as contact_name',
            ]);
        $this->applyPeriod($query, 'bill_returns.created_at', $from, $to);

        $transactions = [];
        foreach ($query->get() as $bill_return) {
            // مرتجع فاتورة مورد نقداً = دخول للصندوق، وغيره (زبون عام/خاص) = خروج منه
            $is_in = $bill_return->bill_type == BillType::SUPPLIER->value;
            $description = 'مرتجع فاتورة رقم ' . $bill_return->bill_id;
            if (!empty($bill_return->contact_name)) {
                $description .= ' - ' . $bill_return->contact_name;
            }
            $transactions[] = [
                'id' => (int) $bill_return->id,
                'reference_type' => 'bill_return',
                'type' => 'مرتجع نقدي',
                'description' => $description,
                'value' => round((float) $bill_return->total_value, 2),
                'sign' => $is_in ? 'in' : 'out',
                'created_at' => $this->getDateTime($bill_return->created_at),
            ];
        }

        return $transactions;
    }

    /* ------------------------------ أدوات ------------------------------ */

    /**
     * المرتجعات النقدية القديمة فقط — المرتجع على الرصيد لا يمسّ الصندوق.
     *
     * المرتجع المستقل الجديد (bill_id = NULL، refund_method = 'رصيد') مُستبعد مرتين:
     * بشرط refund_method = 'نقدي'، وبالـ INNER JOIN على الفاتورة (bill_id = NULL لا يطابق أي فاتورة).
     * كل مرتجع نقدي قديم له bill_id، فلا يُفقد أي صف منها. الـ whereNotNull صريح للتوثيق.
     */
    private function cashReturnsQuery()
    {
        return DB::table('bill_returns')
            ->join('bills', 'bills.id', '=', 'bill_returns.bill_id')
            ->where('bill_returns.store_id', $this->storeId())
            ->whereNotNull('bill_returns.bill_id')
            ->where('bill_returns.refund_method', RefundMethod::CASH->value);
    }

    /**
     * يطبّق الفترة: from شاملة (>=) إن وُجدت، و to بالمقارنة المعطاة ('<=' شاملة أو '<' قبلها تماماً).
     */
    private function applyPeriod($query, string $column, ?string $from, string $to, string $to_operator = '<='): void
    {
        if ($from !== null) {
            $query->where($column, '>=', $from);
        }
        $query->where($column, $to_operator === '<' ? '<' : '<=', $to);
    }

    private function storeId()
    {
        return JWTAuth::user()->id;
    }
}
