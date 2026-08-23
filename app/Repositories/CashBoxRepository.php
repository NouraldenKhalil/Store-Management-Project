<?php

namespace App\Repositories;

use App\enums\BillType;
use App\enums\PaymentDirection;
use App\enums\RefundMethod;
use App\Traits\DateTimeTrait;
use Illuminate\Support\Facades\DB;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * معادلة الصندوق (§4.1):
 *
 * cash_in  = Σ payments(direction='قبض').value
 *          + Σ bills(type='زبون عام').total_value
 *          + Σ bill_returns(refund_method='نقدي' AND bill.type='مورد').total_value
 *
 * cash_out = Σ payments(direction='دفع').value
 *          + Σ bill_returns(refund_method='نقدي' AND bill.type IN ('زبون عام','زبون خاص')).total_value
 *
 * balance  = cash_in − cash_out − Σ expenses.value   (من البداية حتى created_at_to، يتجاهل created_at_from)
 * net      = cash_in(الفترة) − cash_out(الفترة) − Σ expenses(الفترة).value
 *
 * sales_total = Σ bills(type != 'مورد').total_value داخل الفترة — للعرض فقط، خارج المعادلة.
 *
 * لا ازدواج حساب: فواتير 'زبون خاص' و'مورد' المدفوعة تُنشئ سجل payments فتُحتسب من هناك،
 * وفاتورة 'زبون عام' لا تُنشئ دفعة أبداً فتُحتسب من جدول bills. لا تقاطع بين المصدرين.
 */
class CashBoxRepository
{
    use DateTimeTrait;

    public function getCashBoxData(string $created_at_from, string $created_at_to): array
    {
        $period_cash_in = $this->cashIn($created_at_from, $created_at_to);
        $period_cash_out = $this->cashOut($created_at_from, $created_at_to);
        $period_expenses = $this->expensesSum($created_at_from, $created_at_to);

        // الرصيد تراكمي من البداية حتى created_at_to (يتجاهل created_at_from)
        $balance = $this->cashIn(null, $created_at_to)
            - $this->cashOut(null, $created_at_to)
            - $this->expensesSum(null, $created_at_to);

        return [
            'balance' => round($balance, 2),
            'period' => [
                'cash_in' => round($period_cash_in, 2),
                'cash_out' => round($period_cash_out, 2),
                'expenses_total' => round($period_expenses, 2),
                'net' => round($period_cash_in - $period_cash_out - $period_expenses, 2),
                'sales_total' => round($this->salesSum($created_at_from, $created_at_to), 2),
            ],
            'transactions' => $this->getTransactions($created_at_from, $created_at_to),
        ];
    }

    /* ------------------------------ المجاميع ------------------------------ */

    private function cashIn(?string $from, string $to): float
    {
        return $this->paymentsSum(PaymentDirection::IN->value, $from, $to)
            + $this->publicCustomerBillsSum($from, $to)
            + $this->cashReturnsSum([BillType::SUPPLIER->value], $from, $to);
    }

    private function cashOut(?string $from, string $to): float
    {
        return $this->paymentsSum(PaymentDirection::OUT->value, $from, $to)
            + $this->cashReturnsSum(
                [BillType::PUBLIC_CUSTOMER->value, BillType::PRIVATE_CUSTOMER->value],
                $from,
                $to
            );
    }

    private function paymentsSum(string $direction, ?string $from, string $to): float
    {
        $query = DB::table('payments')
            ->where('store_id', $this->storeId())
            ->where('direction', $direction);
        $this->applyPeriod($query, 'created_at', $from, $to);

        return (float) $query->sum('value');
    }

    /**
     * فواتير الزبون العام فقط — هي الوحيدة التي لا تُنشئ سجل دفعة،
     * لذلك تُحتسب من جدول الفواتير مباشرة دون ازدواج.
     */
    private function publicCustomerBillsSum(?string $from, string $to): float
    {
        $query = DB::table('bills')
            ->where('store_id', $this->storeId())
            ->where('type', BillType::PUBLIC_CUSTOMER->value);
        $this->applyPeriod($query, 'created_at', $from, $to);

        return (float) $query->sum('total_value');
    }

    private function cashReturnsSum(array $bill_types, ?string $from, string $to): float
    {
        $query = $this->cashReturnsQuery()->whereIn('bills.type', $bill_types);
        $this->applyPeriod($query, 'bill_returns.created_at', $from, $to);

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

    private function expensesSum(?string $from, string $to): float
    {
        $query = DB::table('expenses')
            ->where('store_id', $this->storeId());
        $this->applyPeriod($query, 'created_at', $from, $to);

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

    private function expenseTransactions(string $from, string $to): array
    {
        $query = DB::table('expenses')
            ->where('store_id', $this->storeId())
            ->select(['id', 'value', 'note', 'created_at']);
        $this->applyPeriod($query, 'created_at', $from, $to);

        $transactions = [];
        foreach ($query->get() as $expense) {
            $transactions[] = [
                'id' => (int) $expense->id,
                'reference_type' => 'expense',
                'type' => 'مصروف',
                'description' => !empty($expense->note) ? $expense->note : 'مصروف',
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
     * المرتجعات النقدية فقط — المرتجع على الرصيد لا يمسّ الصندوق.
     */
    private function cashReturnsQuery()
    {
        return DB::table('bill_returns')
            ->join('bills', 'bills.id', '=', 'bill_returns.bill_id')
            ->where('bill_returns.store_id', $this->storeId())
            ->where('bill_returns.refund_method', RefundMethod::CASH->value);
    }

    private function applyPeriod($query, string $column, ?string $from, string $to): void
    {
        if ($from !== null) {
            $query->where($column, '>=', $from);
        }
        $query->where($column, '<=', $to);
    }

    private function storeId()
    {
        return JWTAuth::user()->id;
    }
}
