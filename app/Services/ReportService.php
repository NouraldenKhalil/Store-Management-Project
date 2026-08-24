<?php

namespace App\Services;

use App\Models\Store;
use App\Traits\ApiResponseTrait;
use Tymon\JWTAuth\Facades\JWTAuth;

class ReportService
{
    use ApiResponseTrait;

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
}
