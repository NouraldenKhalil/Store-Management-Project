<?php

namespace App\Services;

use App\Models\Store;
use App\Repositories\ProfitReportRepository;
use App\Traits\ApiResponseTrait;
use Illuminate\Support\Carbon;
use Tymon\JWTAuth\Facades\JWTAuth;

class ReportService
{
    use ApiResponseTrait;

    private ProfitReportRepository $profitReportRepository;

    public function __construct(ProfitReportRepository $profitReportRepository)
    {
        $this->profitReportRepository = $profitReportRepository;
    }

    public function getReport(array $inputs)
    {
        if (!isset($inputs['created_at_from'])) {
            $inputs['created_at_from'] = '1970-01-01 00:00:00';
        }
        if (!isset($inputs['created_at_to'])) {
            $inputs['created_at_to'] = now()->format('Y-m-d H:i:s');
        }

        $store = JWTAuth::user();
        $contacts = $store->contacts
            ->where('created_at', '>=', $inputs['created_at_from'])
            ->where('created_at', '<=', $inputs['created_at_to'])
            ->select(['debts_value']);

        $neg_debts_value = 0;
        $pos_debts_value = 0;
        foreach ($contacts as $contact) {
            if ($contact['debts_value'] <= 0) {
                $neg_debts_value += $contact['debts_value'];
            } else {
                $pos_debts_value += $contact['debts_value'];
            }
        }

        $customers_count = $store->contacts
            ->where('type', 'زبون')
            ->where('created_at', '>=', $inputs['created_at_from'])
            ->where('created_at', '<=', $inputs['created_at_to'])
            ->count();
        $suppliers_count = $store->contacts
            ->where('created_at', '>=', $inputs['created_at_from'])
            ->where('created_at', '<=', $inputs['created_at_to'])
            ->where('type', 'مورد')->count();

        $bills_count = $store->bills
            ->where('created_at', '>=', $inputs['created_at_from'])
            ->where('created_at', '<=', $inputs['created_at_to'])
            ->count();

        $products_count = $store->products
            ->where('created_at', '>=', $inputs['created_at_from'])
            ->where('created_at', '<=', $inputs['created_at_to'])
            ->count();

        // قيمة بضاعة المخزن = مجموع (الكمية × السعر) لكل منتج.
        // لا تُفلتر بالتاريخ: هذه لقطة لقيمة المخزون الموجود الآن، وليست
        // حركة ضمن فترة — فلترتها بتاريخ الإنشاء تعطي رقماً بلا معنى.
        $products_total_value = 0;
        foreach ($store->products as $product) {
            $products_total_value += $product->quantity * $product->price;
        }

        $bills = $store->bills
            ->where('created_at', '>=', $inputs['created_at_from'])
            ->where('created_at', '<=', $inputs['created_at_to'])
            ->where('type', '!=', 'مورد')
            ->select(['total_value']);
        $total_sales = 0;
        foreach ($bills as $bill) {
            $total_sales += $bill['total_value'];
        }

        $data = [
            'neg_debts_value' => $neg_debts_value,
            'pos_debts_value' => $pos_debts_value,
            'customers_count' => $customers_count,
            'suppliers_count' => $suppliers_count,
            'bills_count' => $bills_count,
            'products_count' => $products_count,
            'products_total_value' => $products_total_value,
            'total_sales' => $total_sales,
        ];
        return $this->sendResponse($data, 'تم الحصول على تقرير');
    }

    /**
     * تقرير الأرباح (§2.12). الافتراضي: من أول الشهر الحالي حتى الآن.
     */
    public function getProfitsReport(array $inputs)
    {
        $created_at_from = !empty($inputs['created_at_from'])
            ? Carbon::parse($inputs['created_at_from'])->format('Y-m-d H:i:s')
            : Carbon::now()->startOfMonth()->format('Y-m-d H:i:s');

        $created_at_to = !empty($inputs['created_at_to'])
            ? $this->endOfPeriod($inputs['created_at_to'])
            : Carbon::now()->format('Y-m-d H:i:s');

        $data = $this->profitReportRepository->getProfitsReport($created_at_from, $created_at_to);

        return $this->sendResponse($data, 'تم الحصول على تقرير الأرباح');
    }

    /**
     * تاريخ نهاية الفترة: إذا وصل بلا وقت (منتصف الليل) يُعتبر نهاية اليوم
     * حتى لا تُستبعد حركات اليوم الأخير عند اختيار فترة من منتقي التواريخ.
     */
    private function endOfPeriod(string $dateTime): string
    {
        $date = Carbon::parse($dateTime);
        if ($date->format('H:i:s') === '00:00:00') {
            $date = $date->endOfDay();
        }
        return $date->format('Y-m-d H:i:s');
    }
}
