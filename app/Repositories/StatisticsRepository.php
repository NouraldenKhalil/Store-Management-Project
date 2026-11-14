<?php

namespace App\Repositories;

use App\enums\BillType;
use App\enums\PaymentDirection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * الإحصائيات (/api/stats/*) — قراءة فقط، تجميع بـ SQL (GROUP BY).
 *
 * التعريفات مطابقة حرفياً لتقرير الأرباح (ProfitReportRepository):
 *
 *   سطر البيع  = سطر فاتورة 'زبون عام' أو 'زبون خاص'
 *                قيمته quantity × price − discount · تكلفته quantity × cost (cost null = 0)
 *   سطر المرتجع = سطر مرتجع بيع (مستقل، أو قديم مرتبط بفاتورة زبون — المرتبط بفاتورة 'مورد' مستبعد)
 *                قيمته quantity × price · تكلفته quantity × cost (cost null = 0)
 *
 *   sales  = Σ قيمة البيع − Σ قيمة المرتجع          (= net_revenue في تقرير الأرباح)
 *   cost   = Σ تكلفة البيع − Σ تكلفة المرتجع        (= net_cogs)
 *   profit = sales − cost                           (= gross_profit، قبل المصاريف)
 *
 * أي أن المرتجعات تُطرح من المبيعات والربح والكميات المباعة في كل الإحصائيات،
 * وتُنسب لفترة/زبون/منتج المرتجع نفسه (تاريخ المرتجع وجهة المرتجع).
 * الكميات المباعة (quantity / sold / sold_quantity) صافية بعد المرتجعات،
 * والمرتجع منها معروض منفصلاً (returned_quantity / returned).
 *
 * المشتريات = Σ (quantity × price − discount) لسطور فواتير 'مورد'.
 *
 * كل الاستعلامات مقيّدة صراحةً بـ store_id، وتستعمل DB::table فتظهر أسماء
 * المنتجات/الجهات المحذوفة ناعماً.
 */
class StatisticsRepository
{
    private const SALE_VALUE = 'bill_items.quantity * bill_items.price - COALESCE(bill_items.discount, 0)';
    private const SALE_COST = 'bill_items.quantity * COALESCE(bill_items.cost, 0)';
    private const RETURN_VALUE = 'bill_return_items.quantity * bill_return_items.price';
    private const RETURN_COST = 'bill_return_items.quantity * COALESCE(bill_return_items.cost, 0)';

    /* =============================== 1. overview =============================== */

    public function overview(string $from, string $to, string $group): array
    {
        $store_id = $this->storeId();
        [$start, $end] = $this->bounds($from, $to);

        $sales = $this->saleLines($store_id, $start, $end)
            ->selectRaw('COALESCE(SUM(' . self::SALE_VALUE . '), 0) AS value')
            ->selectRaw('COALESCE(SUM(' . self::SALE_COST . '), 0) AS cost')
            ->first();

        $returns = $this->returnLines($store_id, $start, $end)
            ->selectRaw('COALESCE(SUM(' . self::RETURN_VALUE . '), 0) AS value')
            ->selectRaw('COALESCE(SUM(' . self::RETURN_COST . '), 0) AS cost')
            ->first();

        $purchases = $this->purchaseLines($store_id, $start, $end)
            ->selectRaw('COALESCE(SUM(' . self::SALE_VALUE . '), 0) AS value')
            ->value('value');

        $bills = DB::table('bills')
            ->where('store_id', $store_id)
            ->whereIn('type', $this->customerTypes())
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw('COUNT(*) AS bills_count, COUNT(DISTINCT contact_id) AS customers_count')
            ->first();

        $payments = DB::table('payments')
            ->where('store_id', $store_id)
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw('COALESCE(SUM(CASE WHEN direction = ? THEN value ELSE 0 END), 0) AS payments_in', [PaymentDirection::IN->value])
            ->selectRaw('COALESCE(SUM(CASE WHEN direction = ? THEN value ELSE 0 END), 0) AS payments_out', [PaymentDirection::OUT->value])
            ->first();

        // نفس ترتيب التقريب في تقرير الأرباح: المكوّنات أولاً ثم المشتقّات
        $sales_revenue = $this->money($sales->value);
        $returns_revenue = $this->money($returns->value);
        $cogs = $this->money($sales->cost);
        $returns_cogs = $this->money($returns->cost);

        $net_sales = $this->money($sales_revenue - $returns_revenue);
        $net_cost = $this->money($cogs - $returns_cogs);
        $profit = $this->money($net_sales - $net_cost);
        $bills_count = (int) $bills->bills_count;

        // السلاسل
        $period = $this->periodExpr($group, 'bills.created_at');
        $sales_series = $this->saleLines($store_id, $start, $end)
            ->selectRaw("$period AS period")
            ->selectRaw('SUM(' . self::SALE_VALUE . ') AS value')
            ->selectRaw('SUM(' . self::SALE_COST . ') AS cost')
            ->groupBy('period')
            ->get()->keyBy('period');

        $return_period = $this->periodExpr($group, 'bill_returns.created_at');
        $returns_series = $this->returnLines($store_id, $start, $end)
            ->selectRaw("$return_period AS period")
            ->selectRaw('SUM(' . self::RETURN_VALUE . ') AS value')
            ->selectRaw('SUM(' . self::RETURN_COST . ') AS cost')
            ->groupBy('period')
            ->get()->keyBy('period');

        $purchases_series = $this->purchaseLines($store_id, $start, $end)
            ->selectRaw("$period AS period")
            ->selectRaw('SUM(' . self::SALE_VALUE . ') AS value')
            ->groupBy('period')
            ->get()->keyBy('period');

        $series = [];
        foreach ($this->periods($from, $to, $group) as $key) {
            $sale = $sales_series->get($key);
            $return = $returns_series->get($key);
            $period_sales = (float) ($sale->value ?? 0) - (float) ($return->value ?? 0);
            $period_cost = (float) ($sale->cost ?? 0) - (float) ($return->cost ?? 0);

            $series[] = [
                'period' => $key,
                'sales' => $this->money($period_sales),
                'profit' => $this->money($period_sales - $period_cost),
                'purchases' => $this->money($purchases_series->get($key)->value ?? 0),
            ];
        }

        return [
            'totals' => [
                'sales' => $net_sales,
                'cost' => $net_cost,
                'profit' => $profit,
                'margin_percent' => $this->percent($profit, $net_sales),
                'purchases' => $this->money($purchases),
                'returns' => $returns_revenue,
                'bills_count' => $bills_count,
                'customers_count' => (int) $bills->customers_count,
                'avg_bill' => $bills_count > 0 ? $this->money($net_sales / $bills_count) : 0.0,
                'payments_in' => $this->money($payments->payments_in),
                'payments_out' => $this->money($payments->payments_out),
            ],
            'series' => $series,
        ];
    }

    /* =============================== 2. products/top =============================== */

    public function topProducts(string $from, string $to, string $sort, int $limit): array
    {
        $store_id = $this->storeId();
        [$start, $end] = $this->bounds($from, $to);

        $sold = $this->saleLines($store_id, $start, $end)
            ->select('bill_items.product_id')
            ->selectRaw('SUM(bill_items.quantity) AS quantity')
            ->selectRaw('SUM(' . self::SALE_VALUE . ') AS value')
            ->selectRaw('SUM(' . self::SALE_COST . ') AS cost')
            ->groupBy('bill_items.product_id')
            ->get()->keyBy('product_id');

        $returned = $this->returnLines($store_id, $start, $end)
            ->select('bill_return_items.product_id')
            ->selectRaw('SUM(bill_return_items.quantity) AS quantity')
            ->selectRaw('SUM(' . self::RETURN_VALUE . ') AS value')
            ->selectRaw('SUM(' . self::RETURN_COST . ') AS cost')
            ->groupBy('bill_return_items.product_id')
            ->get()->keyBy('product_id');

        // دمج صف واحد لكل منتج (بيع و/أو مرتجع في الفترة)
        $rows = [];
        foreach ($sold->keys()->merge($returned->keys())->unique() as $product_id) {
            $s = $sold->get($product_id);
            $r = $returned->get($product_id);
            $sales = $this->money((float) ($s->value ?? 0) - (float) ($r->value ?? 0));
            $cost = $this->money((float) ($s->cost ?? 0) - (float) ($r->cost ?? 0));
            $profit = $this->money($sales - $cost);

            $rows[] = [
                'product_id' => (int) $product_id,
                'quantity' => (int) ($s->quantity ?? 0) - (int) ($r->quantity ?? 0),
                'sales' => $sales,
                'cost' => $cost,
                'profit' => $profit,
                'margin_percent' => $this->percent($profit, $sales),
                'returned_quantity' => (int) ($r->quantity ?? 0),
            ];
        }

        $rows = $this->sortAndLimit($rows, [$sort, 'sales'], 'product_id', $limit);
        $info = $this->productsInfo(array_column($rows, 'product_id'));

        $products = [];
        foreach ($rows as $row) {
            $product = $info->get($row['product_id']);
            $products[] = [
                'product_id' => $row['product_id'],
                'name' => $product->name ?? null,
                'unit' => $product->unit_name ?? null,
                'quantity' => $row['quantity'],
                'sales' => $row['sales'],
                'cost' => $row['cost'],
                'profit' => $row['profit'],
                'margin_percent' => $row['margin_percent'],
                'returned_quantity' => $row['returned_quantity'],
            ];
        }

        return ['products' => $products];
    }

    /* =============================== 3. products/movement =============================== */

    /**
     * @param array<int, int> $product_ids بالترتيب المطلوب
     */
    public function productsMovement(string $from, string $to, string $group, array $product_ids): array
    {
        $store_id = $this->storeId();
        [$start, $end] = $this->bounds($from, $to);
        $period = $this->periodExpr($group, 'bills.created_at');
        $return_period = $this->periodExpr($group, 'bill_returns.created_at');

        $sold = $this->saleLines($store_id, $start, $end)
            ->whereIn('bill_items.product_id', $product_ids)
            ->select('bill_items.product_id')
            ->selectRaw("$period AS period")
            ->selectRaw('SUM(bill_items.quantity) AS quantity')
            ->selectRaw('SUM(' . self::SALE_VALUE . ') AS value')
            ->groupBy('bill_items.product_id', 'period')
            ->get()->keyBy(fn ($row) => $row->product_id . '|' . $row->period);

        $returned = $this->returnLines($store_id, $start, $end)
            ->whereIn('bill_return_items.product_id', $product_ids)
            ->select('bill_return_items.product_id')
            ->selectRaw("$return_period AS period")
            ->selectRaw('SUM(bill_return_items.quantity) AS quantity')
            ->selectRaw('SUM(' . self::RETURN_VALUE . ') AS value')
            ->groupBy('bill_return_items.product_id', 'period')
            ->get()->keyBy(fn ($row) => $row->product_id . '|' . $row->period);

        $purchased = $this->purchaseLines($store_id, $start, $end)
            ->whereIn('bill_items.product_id', $product_ids)
            ->select('bill_items.product_id')
            ->selectRaw("$period AS period")
            ->selectRaw('SUM(bill_items.quantity) AS quantity')
            ->groupBy('bill_items.product_id', 'period')
            ->get()->keyBy(fn ($row) => $row->product_id . '|' . $row->period);

        $periods = $this->periods($from, $to, $group);
        $info = $this->productsInfo($product_ids);

        $products = [];
        foreach ($product_ids as $product_id) {
            $series = [];
            $total_sold = 0;
            $total_purchased = 0;
            $total_returned = 0;
            $total_sales = 0.0;

            foreach ($periods as $key) {
                $s = $sold->get($product_id . '|' . $key);
                $r = $returned->get($product_id . '|' . $key);
                $p = $purchased->get($product_id . '|' . $key);

                $period_sold = (int) ($s->quantity ?? 0) - (int) ($r->quantity ?? 0);
                $period_purchased = (int) ($p->quantity ?? 0);
                $period_sales = (float) ($s->value ?? 0) - (float) ($r->value ?? 0);

                $total_sold += $period_sold;
                $total_purchased += $period_purchased;
                $total_returned += (int) ($r->quantity ?? 0);
                $total_sales += $period_sales;

                $series[] = [
                    'period' => $key,
                    'sold' => $period_sold,
                    'purchased' => $period_purchased,
                    'sales' => $this->money($period_sales),
                ];
            }

            $product = $info->get($product_id);
            $products[] = [
                'product_id' => (int) $product_id,
                'name' => $product->name ?? null,
                'unit' => $product->unit_name ?? null,
                'totals' => [
                    'sold' => $total_sold,
                    'purchased' => $total_purchased,
                    'returned' => $total_returned,
                    'sales' => $this->money($total_sales),
                ],
                'series' => $series,
            ];
        }

        return ['products' => $products];
    }

    /* =============================== 4. customers/top =============================== */

    public function topCustomers(string $from, string $to, string $sort, int $limit): array
    {
        $store_id = $this->storeId();
        [$start, $end] = $this->bounds($from, $to);

        $sold = $this->privateSaleLines($store_id, $start, $end)
            ->select('bills.contact_id')
            ->selectRaw('COUNT(DISTINCT bills.id) AS bills_count')
            ->selectRaw('SUM(bill_items.quantity) AS quantity')
            ->selectRaw('SUM(' . self::SALE_VALUE . ') AS value')
            ->selectRaw('SUM(' . self::SALE_COST . ') AS cost')
            ->selectRaw('MAX(bills.created_at) AS last_purchase_at')
            ->groupBy('bills.contact_id')
            ->get()->keyBy('contact_id');

        $returned = $this->customerReturns($store_id, $start, $end, $sold->keys()->all());

        $rows = [];
        foreach ($sold as $contact_id => $s) {
            $r = $returned->get($contact_id);
            $sales = $this->money((float) $s->value - (float) ($r->value ?? 0));
            $cost = (float) $s->cost - (float) ($r->cost ?? 0);

            $rows[] = [
                'contact_id' => (int) $contact_id,
                'bills_count' => (int) $s->bills_count,
                'quantity' => (int) $s->quantity - (int) ($r->quantity ?? 0),
                'sales' => $sales,
                'profit' => $this->money($sales - $this->money($cost)),
                'last_purchase_at' => Carbon::parse($s->last_purchase_at)->format('Y-m-d H:i:s'),
            ];
        }

        $sort_key = $sort === 'bills' ? 'bills_count' : $sort;
        $rows = $this->sortAndLimit($rows, [$sort_key, 'sales'], 'contact_id', $limit);
        $names = $this->contactNames(array_column($rows, 'contact_id'));

        $customers = [];
        foreach ($rows as $row) {
            $customers[] = [
                'contact_id' => $row['contact_id'],
                'name' => $names->get($row['contact_id']),
                'bills_count' => $row['bills_count'],
                'quantity' => $row['quantity'],
                'sales' => $row['sales'],
                'profit' => $row['profit'],
                'last_purchase_at' => $row['last_purchase_at'],
            ];
        }

        return ['customers' => $customers];
    }

    /* =============================== 5. customers/compare =============================== */

    /**
     * @param array<int, int> $contact_ids بالترتيب المطلوب
     */
    public function compareCustomers(string $from, string $to, string $group, array $contact_ids): array
    {
        $store_id = $this->storeId();
        [$start, $end] = $this->bounds($from, $to);
        $period = $this->periodExpr($group, 'bills.created_at');
        $return_period = $this->periodExpr($group, 'bill_returns.created_at');

        $sold = $this->privateSaleLines($store_id, $start, $end)
            ->whereIn('bills.contact_id', $contact_ids)
            ->select('bills.contact_id')
            ->selectRaw("$period AS period")
            ->selectRaw('SUM(' . self::SALE_VALUE . ') AS value')
            ->selectRaw('SUM(' . self::SALE_COST . ') AS cost')
            ->groupBy('bills.contact_id', 'period')
            ->get()->keyBy(fn ($row) => $row->contact_id . '|' . $row->period);

        $returned = $this->returnLines($store_id, $start, $end)
            ->whereIn('bill_returns.contact_id', $contact_ids)
            ->select('bill_returns.contact_id')
            ->selectRaw("$return_period AS period")
            ->selectRaw('SUM(' . self::RETURN_VALUE . ') AS value')
            ->selectRaw('SUM(' . self::RETURN_COST . ') AS cost')
            ->groupBy('bill_returns.contact_id', 'period')
            ->get()->keyBy(fn ($row) => $row->contact_id . '|' . $row->period);

        $bill_counts = DB::table('bills')
            ->where('store_id', $store_id)
            ->where('type', BillType::PRIVATE_CUSTOMER->value)
            ->whereIn('contact_id', $contact_ids)
            ->whereBetween('created_at', [$start, $end])
            ->select('contact_id')
            ->selectRaw('COUNT(*) AS bills_count')
            ->groupBy('contact_id')
            ->pluck('bills_count', 'contact_id');

        $periods = $this->periods($from, $to, $group);
        $names = $this->contactNames($contact_ids);

        $customers = [];
        foreach ($contact_ids as $contact_id) {
            $series = [];
            $total_sales = 0.0;
            $total_cost = 0.0;

            foreach ($periods as $key) {
                $s = $sold->get($contact_id . '|' . $key);
                $r = $returned->get($contact_id . '|' . $key);
                $period_sales = (float) ($s->value ?? 0) - (float) ($r->value ?? 0);
                $total_sales += $period_sales;
                $total_cost += (float) ($s->cost ?? 0) - (float) ($r->cost ?? 0);

                $series[] = ['period' => $key, 'sales' => $this->money($period_sales)];
            }

            $sales = $this->money($total_sales);
            $customers[] = [
                'contact_id' => (int) $contact_id,
                'name' => $names->get($contact_id),
                'totals' => [
                    'sales' => $sales,
                    'bills_count' => (int) ($bill_counts[$contact_id] ?? 0),
                    'profit' => $this->money($sales - $this->money($total_cost)),
                ],
                'series' => $series,
            ];
        }

        return ['customers' => $customers];
    }

    /* =============================== 6. products/{product}/customers =============================== */

    public function productCustomers(int $product_id, string $from, string $to, int $limit): array
    {
        $store_id = $this->storeId();
        [$start, $end] = $this->bounds($from, $to);

        $sold = $this->privateSaleLines($store_id, $start, $end)
            ->where('bill_items.product_id', $product_id)
            ->select('bills.contact_id')
            ->selectRaw('COUNT(DISTINCT bills.id) AS bills_count')
            ->selectRaw('SUM(bill_items.quantity) AS quantity')
            ->selectRaw('SUM(' . self::SALE_VALUE . ') AS value')
            ->selectRaw('MAX(bills.created_at) AS last_purchase_at')
            ->groupBy('bills.contact_id')
            ->get()->keyBy('contact_id');

        $returned = $this->customerReturns($store_id, $start, $end, $sold->keys()->all(), $product_id);

        $rows = [];
        foreach ($sold as $contact_id => $s) {
            $r = $returned->get($contact_id);
            $rows[] = [
                'contact_id' => (int) $contact_id,
                'quantity' => (int) $s->quantity - (int) ($r->quantity ?? 0),
                'sales' => $this->money((float) $s->value - (float) ($r->value ?? 0)),
                'bills_count' => (int) $s->bills_count,
                'last_purchase_at' => Carbon::parse($s->last_purchase_at)->format('Y-m-d H:i:s'),
            ];
        }

        $rows = $this->sortAndLimit($rows, ['quantity', 'sales'], 'contact_id', $limit);
        $names = $this->contactNames(array_column($rows, 'contact_id'));
        $product = $this->productsInfo([$product_id])->get($product_id);

        $customers = [];
        foreach ($rows as $row) {
            $customers[] = [
                'contact_id' => $row['contact_id'],
                'name' => $names->get($row['contact_id']),
                'quantity' => $row['quantity'],
                'sales' => $row['sales'],
                'bills_count' => $row['bills_count'],
                'last_purchase_at' => $row['last_purchase_at'],
            ];
        }

        return [
            'product' => [
                'id' => $product_id,
                'name' => $product->name ?? null,
                'unit' => $product->unit_name ?? null,
            ],
            'customers' => $customers,
        ];
    }

    /* =============================== 7. suppliers/{contact}/products =============================== */

    /**
     * المنتجات التي وردت في فواتير 'مورد' لهذه الجهة ضمن الفترة.
     *
     * تنبيه: لا يوجد تتبّع دفعات (batch) في النظام — لا يُعرف من أي شحنة بيعت كل قطعة.
     * لذلك sold_quantity / sales / profit = كل مبيعات المنتج للزبائن في الفترة
     * (من أي مورد كانت)، صافية بعد المرتجعات. sell_through_percent تقريبي بالضرورة.
     */
    public function supplierProducts(int $contact_id, string $contact_name, string $from, string $to): array
    {
        $store_id = $this->storeId();
        [$start, $end] = $this->bounds($from, $to);

        $purchased = $this->purchaseLines($store_id, $start, $end)
            ->where('bills.contact_id', $contact_id)
            ->select('bill_items.product_id')
            ->selectRaw('SUM(bill_items.quantity) AS quantity')
            ->selectRaw('SUM(' . self::SALE_VALUE . ') AS value')
            ->groupBy('bill_items.product_id')
            ->get()->keyBy('product_id');

        $product_ids = $purchased->keys()->map(fn ($id) => (int) $id)->all();

        $sold = collect();
        $returned = collect();
        if ($product_ids !== []) {
            $sold = $this->saleLines($store_id, $start, $end)
                ->whereIn('bill_items.product_id', $product_ids)
                ->select('bill_items.product_id')
                ->selectRaw('SUM(bill_items.quantity) AS quantity')
                ->selectRaw('SUM(' . self::SALE_VALUE . ') AS value')
                ->selectRaw('SUM(' . self::SALE_COST . ') AS cost')
                ->groupBy('bill_items.product_id')
                ->get()->keyBy('product_id');

            $returned = $this->returnLines($store_id, $start, $end)
                ->whereIn('bill_return_items.product_id', $product_ids)
                ->select('bill_return_items.product_id')
                ->selectRaw('SUM(bill_return_items.quantity) AS quantity')
                ->selectRaw('SUM(' . self::RETURN_VALUE . ') AS value')
                ->selectRaw('SUM(' . self::RETURN_COST . ') AS cost')
                ->groupBy('bill_return_items.product_id')
                ->get()->keyBy('product_id');
        }

        $info = $this->productsInfo($product_ids);
        $totals = [
            'purchased_quantity' => 0,
            'purchases_value' => 0.0,
            'sold_quantity' => 0,
            'sales' => 0.0,
            'profit' => 0.0,
        ];

        $products = [];
        foreach ($purchased as $product_id => $p) {
            $s = $sold->get($product_id);
            $r = $returned->get($product_id);
            $product = $info->get($product_id);

            $purchased_quantity = (int) $p->quantity;
            $purchases_value = $this->money($p->value);
            $sold_quantity = (int) ($s->quantity ?? 0) - (int) ($r->quantity ?? 0);
            $sales = $this->money((float) ($s->value ?? 0) - (float) ($r->value ?? 0));
            $cost = $this->money((float) ($s->cost ?? 0) - (float) ($r->cost ?? 0));
            $profit = $this->money($sales - $cost);

            $totals['purchased_quantity'] += $purchased_quantity;
            $totals['purchases_value'] += $purchases_value;
            $totals['sold_quantity'] += $sold_quantity;
            $totals['sales'] += $sales;
            $totals['profit'] += $profit;

            $products[] = [
                'product_id' => (int) $product_id,
                'name' => $product->name ?? null,
                'unit' => $product->unit_name ?? null,
                'purchased_quantity' => $purchased_quantity,
                'purchases_value' => $purchases_value,
                'sold_quantity' => $sold_quantity,
                'sales' => $sales,
                'profit' => $profit,
                'current_stock' => (int) ($product->quantity ?? 0),
                'sell_through_percent' => $purchased_quantity > 0
                    ? $this->money($sold_quantity / $purchased_quantity * 100)
                    : null,
            ];
        }

        usort($products, function ($a, $b) {
            return [$b['purchases_value'], $a['product_id']] <=> [$a['purchases_value'], $b['product_id']];
        });

        return [
            'supplier' => ['id' => $contact_id, 'name' => $contact_name],
            'totals' => [
                'purchased_quantity' => $totals['purchased_quantity'],
                'purchases_value' => $this->money($totals['purchases_value']),
                'sold_quantity' => $totals['sold_quantity'],
                'sales' => $this->money($totals['sales']),
                'profit' => $this->money($totals['profit']),
            ],
            'products' => $products,
        ];
    }

    /* ------------------------------ الاستعلامات الأساسية ------------------------------ */

    /** سطور البيع: فواتير 'زبون عام' و'زبون خاص' (كتقرير الأرباح). */
    private function saleLines(int $store_id, string $start, string $end): Builder
    {
        return $this->billLines($store_id, $start, $end, $this->customerTypes());
    }

    /** سطور البيع لفواتير 'زبون خاص' فقط (لها جهة اتصال). */
    private function privateSaleLines(int $store_id, string $start, string $end): Builder
    {
        return $this->billLines($store_id, $start, $end, [BillType::PRIVATE_CUSTOMER->value])
            ->whereNotNull('bills.contact_id');
    }

    /** سطور الشراء: فواتير 'مورد'. */
    private function purchaseLines(int $store_id, string $start, string $end): Builder
    {
        return $this->billLines($store_id, $start, $end, [BillType::SUPPLIER->value]);
    }

    private function billLines(int $store_id, string $start, string $end, array $types): Builder
    {
        return DB::table('bill_items')
            ->join('bills', 'bills.id', '=', 'bill_items.bill_id')
            ->where('bill_items.store_id', $store_id)
            ->where('bills.store_id', $store_id)
            ->whereIn('bills.type', $types)
            ->where('bills.created_at', '>=', $start)
            ->where('bills.created_at', '<=', $end);
    }

    /**
     * سطور مرتجعات البيع: المستقلة + القديمة المرتبطة بفواتير زبائن
     * (المرتبطة بفاتورة 'مورد' مستبعدة) — كتقرير الأرباح تماماً.
     */
    private function returnLines(int $store_id, string $start, string $end): Builder
    {
        return DB::table('bill_return_items')
            ->join('bill_returns', 'bill_returns.id', '=', 'bill_return_items.bill_return_id')
            ->leftJoin('bills', 'bills.id', '=', 'bill_returns.bill_id')
            ->where('bill_return_items.store_id', $store_id)
            ->where('bill_returns.store_id', $store_id)
            ->where(function ($query) {
                $query->whereNull('bills.id')
                    ->orWhere('bills.type', '!=', BillType::SUPPLIER->value);
            })
            ->where('bill_returns.created_at', '>=', $start)
            ->where('bill_returns.created_at', '<=', $end);
    }

    /**
     * مرتجعات الجهات المحددة مجمّعة حسب الجهة (اختيارياً لمنتج واحد).
     */
    private function customerReturns(int $store_id, string $start, string $end, array $contact_ids, ?int $product_id = null)
    {
        if ($contact_ids === []) {
            return collect();
        }

        $query = $this->returnLines($store_id, $start, $end)
            ->whereIn('bill_returns.contact_id', $contact_ids);
        if ($product_id !== null) {
            $query->where('bill_return_items.product_id', $product_id);
        }

        return $query
            ->select('bill_returns.contact_id')
            ->selectRaw('SUM(bill_return_items.quantity) AS quantity')
            ->selectRaw('SUM(' . self::RETURN_VALUE . ') AS value')
            ->selectRaw('SUM(' . self::RETURN_COST . ') AS cost')
            ->groupBy('bill_returns.contact_id')
            ->get()->keyBy('contact_id');
    }

    /** اسم المنتج والوحدة والمخزون الحالي (يشمل المحذوف ناعماً). */
    private function productsInfo(array $product_ids)
    {
        if ($product_ids === []) {
            return collect();
        }

        return DB::table('products')
            ->leftJoin('units', 'units.id', '=', 'products.unit_id')
            ->where('products.store_id', $this->storeId())
            ->whereIn('products.id', $product_ids)
            ->select(['products.id', 'products.name', 'products.quantity', 'units.name as unit_name'])
            ->get()->keyBy('id');
    }

    /** أسماء الجهات (يشمل المحذوف ناعماً). */
    private function contactNames(array $contact_ids)
    {
        if ($contact_ids === []) {
            return collect();
        }

        return DB::table('contacts')
            ->where('store_id', $this->storeId())
            ->whereIn('id', $contact_ids)
            ->pluck('name', 'id');
    }

    /* ------------------------------ الفترات ------------------------------ */

    /**
     * مفتاح الفترة في SQL: day → Y-m-d · week → اثنين الأسبوع Y-m-d · month → Y-m.
     */
    private function periodExpr(string $group, string $column): string
    {
        return match ($group) {
            'week' => "DATE_FORMAT(DATE_SUB(DATE($column), INTERVAL WEEKDAY($column) DAY), '%Y-%m-%d')",
            'month' => "DATE_FORMAT($column, '%Y-%m')",
            default => "DATE_FORMAT($column, '%Y-%m-%d')",
        };
    }

    /**
     * كل مفاتيح الفترات من from إلى to تصاعدياً (للتعبئة بالأصفار).
     *
     * @return array<int, string>
     */
    private function periods(string $from, string $to, string $group): array
    {
        $end = Carbon::parse($to)->startOfDay();
        $keys = [];

        if ($group === 'month') {
            $cursor = Carbon::parse($from)->startOfMonth();
            while ($cursor->lte($end)) {
                $keys[] = $cursor->format('Y-m');
                $cursor->addMonthNoOverflow();
            }
        } elseif ($group === 'week') {
            $cursor = Carbon::parse($from)->startOfWeek(Carbon::MONDAY);
            while ($cursor->lte($end)) {
                $keys[] = $cursor->format('Y-m-d');
                $cursor->addWeek();
            }
        } else {
            $cursor = Carbon::parse($from)->startOfDay();
            while ($cursor->lte($end)) {
                $keys[] = $cursor->format('Y-m-d');
                $cursor->addDay();
            }
        }

        return $keys;
    }

    /**
     * @return array{0: string, 1: string} [from 00:00:00, to 23:59:59]
     */
    private function bounds(string $from, string $to): array
    {
        return [
            Carbon::parse($from)->startOfDay()->format('Y-m-d H:i:s'),
            Carbon::parse($to)->endOfDay()->format('Y-m-d H:i:s'),
        ];
    }

    /* ------------------------------ أدوات ------------------------------ */

    /**
     * ترتيب تنازلي بالمفاتيح المعطاة ثم تصاعدي بالمعرّف (ثبات النتائج)، ثم القصّ.
     */
    private function sortAndLimit(array $rows, array $keys, string $id_key, int $limit): array
    {
        usort($rows, function ($a, $b) use ($keys, $id_key) {
            foreach ($keys as $key) {
                $cmp = $b[$key] <=> $a[$key];
                if ($cmp !== 0) {
                    return $cmp;
                }
            }
            return $a[$id_key] <=> $b[$id_key];
        });

        return array_slice($rows, 0, $limit);
    }

    private function customerTypes(): array
    {
        return [BillType::PUBLIC_CUSTOMER->value, BillType::PRIVATE_CUSTOMER->value];
    }

    /** نسبة مئوية مقرّبة؛ 0 إذا كان المقام صفراً. */
    private function percent(float $part, float $whole): float
    {
        return $whole == 0.0 ? 0.0 : $this->money($part / $whole * 100);
    }

    /** تقريب لخانتين مع تحويل -0.0 إلى 0.0 (كتقرير الأرباح). */
    private function money(mixed $value): float
    {
        $rounded = round((float) $value, 2);
        return $rounded == 0.0 ? 0.0 : $rounded;
    }

    private function storeId(): int
    {
        return (int) JWTAuth::user()->id;
    }
}
