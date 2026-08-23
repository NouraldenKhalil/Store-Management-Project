<?php

namespace App\Repositories;

use App\enums\BillType;
use App\enums\RefundMethod;
use App\Exceptions\NotAvailableDeleteException;
use App\Models\Bill;
use App\Models\BillReturn;
use App\Models\BillReturnItem;
use Illuminate\Support\Facades\DB;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * قواعد المرتجع (§4.3):
 *
 * التحقق: لكل سطر، الكمية ≤ (كمية المنتج في الفاتورة − مجموع ما أُرجع سابقاً من نفس المنتج
 *          في نفس الفاتورة)، والسعر يجب أن يطابق سعر السطر في الفاتورة الأصلية.
 *
 * أثر المخزون:
 *   'زبون عام' أو 'زبون خاص' (مبيع) → product.quantity += returned   (البضاعة ترجع للمخزن)
 *   'مورد' (شراء)                   → product.quantity -= returned   (تخرج للمورد، مع التحقق من الكفاية)
 *
 * أثر المال:
 *   'زبون خاص' + 'رصيد' → debts_value += total_value
 *   'مورد'     + 'رصيد' → debts_value -= total_value
 *   'زبون عام' + 'رصيد' → ممنوع (422)
 *   أي 'نقدي'           → لا أثر على الرصيد إطلاقاً؛ أثر الصندوق يُشتق لاحقاً في CashBoxRepository
 *                          من refund_method مع نوع الفاتورة الأم. لا يُكتب أي سجل دفعة هنا.
 *
 * الحذف يعكس كل ما سبق بالضبط.
 *
 * ملاحظة: NotAvailableDeleteException هو الاستثناء الوحيد المسجَّل في bootstrap/app.php
 * الذي يُصيّر مغلّف الخطأ المطلوب (success=false + error_message + 422)، لذلك تُرمى عبره
 * كل أخطاء العمل هنا وليس أخطاء الحذف فقط.
 */
class BillReturnRepository
{
    public function find(int $bill_return_id)
    {
        return BillReturn::query()
            ->where('store_id', JWTAuth::user()->id)
            ->find($bill_return_id);
    }

    public function create(array $data, Bill $bill)
    {
        return DB::transaction(function () use ($data, $bill) {
            $store_id = JWTAuth::user()->id;
            $this->checkBillOwnership($bill, $store_id);

            $refund_method = $data['refund_method'];

            // فاتورة الزبون العام لا تملك رصيداً (§4.3)
            if ($bill->type == BillType::PUBLIC_CUSTOMER->value
                && $refund_method == RefundMethod::BALANCE->value) {
                throw new NotAvailableDeleteException('فاتورة الزبون العام لا تملك رصيداً، اختر الاسترجاع نقداً');
            }

            if ($refund_method == RefundMethod::BALANCE->value && empty($bill->contact_id)) {
                throw new NotAvailableDeleteException('لا يمكن الاسترجاع على الرصيد لفاتورة بلا جهة اتصال');
            }

            $lines = $this->validateLines($data['items'], $bill);
            $total_value = 0;
            foreach ($lines as $line) {
                $total_value += $line['quantity'] * $line['price'];
            }

            $billReturn = BillReturn::create([
                'bill_id' => $bill->id,
                'contact_id' => $bill->contact_id,
                'total_value' => $total_value,
                'refund_method' => $refund_method,
                'note' => $data['note'] ?? null,
                'created_at' => $data['created_at'],
                'store_id' => $store_id,
            ]);

            $productRepository = app(ProductRepository::class);
            foreach ($lines as $line) {
                BillReturnItem::create([
                    'bill_return_id' => $billReturn->id,
                    'product_id' => $line['product_id'],
                    'quantity' => $line['quantity'],
                    'price' => $line['price'],
                    'created_at' => $data['created_at'],
                    'store_id' => $store_id,
                ]);

                $product = $productRepository->find($line['product_id']);
                if ($product == null) {
                    throw new NotAvailableDeleteException('أحد المنتجات المختارة غير موجود');
                }

                if ($bill->type == BillType::SUPPLIER->value) {
                    // مرتجع لمورد: البضاعة تخرج من المخزن
                    if ($product->quantity < $line['quantity']) {
                        throw new NotAvailableDeleteException("الكمية الموجودة لديك من المنتج $product->name غير كافية من أجل استرجاعها للمورد");
                    }
                    $productRepository->update_quantity(-($line['quantity']), $product);
                } else {
                    // مرتجع مبيع (زبون عام أو خاص): البضاعة ترجع للمخزن
                    $productRepository->update_quantity($line['quantity'], $product);
                }
            }

            $this->applyBalanceEffect($billReturn, $bill, 1);

            return $billReturn->load(['items', 'contact']);
        });
    }

    public function delete(BillReturn $billReturn)
    {
        return DB::transaction(function () use ($billReturn) {
            $store_id = JWTAuth::user()->id;
            if ($billReturn->store_id != $store_id) {
                throw new NotAvailableDeleteException('المرتجع غير موجود');
            }

            $bill = $billReturn->bill;
            if ($bill == null) {
                throw new NotAvailableDeleteException('الفاتورة الأصلية للمرتجع غير موجودة');
            }

            $productRepository = app(ProductRepository::class);
            foreach ($billReturn->items as $item) {
                $product = $productRepository->find($item->product_id);
                if ($product == null) {
                    // المنتج محذوف — لا يوجد مخزون لعكس أثره عليه
                    continue;
                }

                if ($bill->type == BillType::SUPPLIER->value) {
                    // كان الأثر: -الكمية، والعكس: +الكمية
                    $productRepository->update_quantity($item->quantity, $product);
                } else {
                    // كان الأثر: +الكمية، والعكس: -الكمية مع التحقق من الكفاية
                    if ($product->quantity < $item->quantity) {
                        throw new NotAvailableDeleteException("الكمية الموجودة لديك من المنتج $product->name غير كافية من أجل حذف المرتجع");
                    }
                    $productRepository->update_quantity(-($item->quantity), $product);
                }
            }

            $this->applyBalanceEffect($billReturn, $bill, -1);

            $billReturn->items()->delete();
            return $billReturn->delete();
        });
    }

    public function getAllBillReturns(array $filters)
    {
        $query = BillReturn::with(['bill', 'contact', 'items', 'items.product'])
            ->where('store_id', JWTAuth::user()->id)
            ->orderBy('created_at', 'desc');

        if (!empty($filters['bill_id'])) {
            $query->where('bill_id', $filters['bill_id']);
        }

        if (!empty($filters['contact_id'])) {
            $query->where('contact_id', $filters['contact_id']);
        }

        if (!empty($filters['refund_method'])) {
            $query->where('refund_method', $filters['refund_method']);
        }

        if (!empty($filters['created_at_from'])) {
            $query->whereDate('created_at', '>=', $filters['created_at_from']);
        }

        if (!empty($filters['created_at_to'])) {
            $query->whereDate('created_at', '<=', $filters['created_at_to']);
        }

        return $query->get();
    }

    /**
     * مجموع ما أُرجع سابقاً من كل منتج في هذه الفاتورة: [product_id => quantity]
     */
    public function getReturnedQuantities(Bill $bill): array
    {
        $rows = DB::table('bill_return_items')
            ->join('bill_returns', 'bill_returns.id', '=', 'bill_return_items.bill_return_id')
            ->where('bill_returns.bill_id', $bill->id)
            ->where('bill_returns.store_id', JWTAuth::user()->id)
            ->groupBy('bill_return_items.product_id')
            ->select('bill_return_items.product_id as product_id')
            ->selectRaw('SUM(bill_return_items.quantity) as returned_quantity')
            ->get();

        $quantities = [];
        foreach ($rows as $row) {
            $quantities[(int) $row->product_id] = (int) $row->returned_quantity;
        }
        return $quantities;
    }

    /* ------------------------------ أدوات داخلية ------------------------------ */

    /**
     * التحقق من سطور المرتجع مقابل الفاتورة الأصلية (§4.3) وإرجاعها مطبَّعة.
     *
     * @return array<int, array{product_id:int, quantity:int, price:float}>
     */
    private function validateLines(array $items, Bill $bill): array
    {
        $bill->loadMissing(['bill_items', 'bill_items.product']);

        $bill_quantities = [];   // [product_id => الكمية في الفاتورة]
        $bill_prices = [];       // [product_id => [الأسعار الواردة في الفاتورة]]
        $product_names = [];     // [product_id => الاسم للرسائل]
        foreach ($bill->bill_items as $bill_item) {
            $product_id = (int) $bill_item->product_id;
            $bill_quantities[$product_id] = ($bill_quantities[$product_id] ?? 0) + (int) $bill_item->quantity;
            $bill_prices[$product_id][] = (float) $bill_item->price;
            $product_names[$product_id] = $bill_item->product->name ?? ('رقم ' . $product_id);
        }

        $returned_quantities = $this->getReturnedQuantities($bill);

        $lines = [];
        $requested_quantities = [];
        foreach ($items as $item) {
            $product_id = (int) $item['product_id'];
            $quantity = (int) $item['quantity'];
            $price = (float) $item['price'];

            if ($quantity <= 0) {
                continue;
            }

            if (!isset($bill_quantities[$product_id])) {
                $product = app(ProductRepository::class)->find($product_id);
                $missing_name = $product->name ?? ('رقم ' . $product_id);
                throw new NotAvailableDeleteException("المنتج $missing_name غير موجود في الفاتورة الأصلية");
            }

            $name = $product_names[$product_id];

            if (!$this->matchesOriginalPrice($price, $bill_prices[$product_id])) {
                throw new NotAvailableDeleteException("سعر المنتج $name لا يطابق سعره في الفاتورة الأصلية");
            }

            $requested_quantities[$product_id] = ($requested_quantities[$product_id] ?? 0) + $quantity;
            $lines[] = [
                'product_id' => $product_id,
                'quantity' => $quantity,
                'price' => $price,
            ];
        }

        if (empty($lines)) {
            throw new NotAvailableDeleteException('يجب اختيار كمية مرتجعة واحدة على الأقل');
        }

        foreach ($requested_quantities as $product_id => $requested) {
            $available = $bill_quantities[$product_id] - ($returned_quantities[$product_id] ?? 0);
            if ($requested > $available) {
                $name = $product_names[$product_id];
                throw new NotAvailableDeleteException("الكمية المرتجعة من المنتج $name أكبر من الكمية المتاحة للاسترجاع ($available)");
            }
        }

        return $lines;
    }

    private function matchesOriginalPrice(float $price, array $original_prices): bool
    {
        foreach ($original_prices as $original_price) {
            if (abs($price - $original_price) < 0.001) {
                return true;
            }
        }
        return false;
    }

    /**
     * أثر المرتجع على رصيد جهة الاتصال (§4.3).
     * $direction = 1 عند الإنشاء و -1 عند الحذف (عكس الأثر).
     *
     * الاسترجاع النقدي لا يمسّ الرصيد إطلاقاً — أثره على الصندوق مشتق من
     * refund_method مع نوع الفاتورة داخل CashBoxRepository، ولا يُكتب له سجل دفعة.
     */
    private function applyBalanceEffect(BillReturn $billReturn, Bill $bill, int $direction): void
    {
        if ($billReturn->refund_method != RefundMethod::BALANCE->value) {
            return;
        }

        if ($bill->type != BillType::PRIVATE_CUSTOMER->value
            && $bill->type != BillType::SUPPLIER->value) {
            return;
        }

        if (empty($billReturn->contact_id)) {
            return;
        }

        $contactRepository = app(ContactRepository::class);
        $contact = $contactRepository->find($billReturn->contact_id);
        if ($contact == null) {
            return;
        }

        // زبون خاص: debts_value += total_value  |  مورد: debts_value -= total_value
        $value = $bill->type == BillType::PRIVATE_CUSTOMER->value
            ? $billReturn->total_value
            : -($billReturn->total_value);

        $contactRepository->update_debts_value($direction * $value, $contact);
    }

    private function checkBillOwnership(Bill $bill, $store_id): void
    {
        if ($bill->store_id != $store_id) {
            throw new NotAvailableDeleteException('الفاتورة غير موجودة');
        }
    }
}
