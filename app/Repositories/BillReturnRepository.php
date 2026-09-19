<?php

namespace App\Repositories;

use App\enums\BillType;
use App\enums\ContactType;
use App\enums\RefundMethod;
use App\Exceptions\NotAvailableDeleteException;
use App\Models\Bill;
use App\Models\BillReturn;
use App\Models\BillReturnItem;
use App\Models\Contact;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * المرتجع (مواصفات 1.3.0 §3.6) — مستند مستقل غير مربوط بفاتورة.
 *
 * الإنشاء (مرتجع مستقل):
 *   - جهة الاتصال إلزامية ونوعها 'زبون' أو 'زبون ومورد' فقط.
 *   - bill_id = null · refund_method = 'رصيد' دائماً.
 *   - المخزون: product.quantity += الكمية   (البضاعة ترجع للمخزن)
 *   - الرصيد:  debts_value += total_value    (ينقص ما على الزبون — §0.1)
 *   - التكلفة: bill_return_items.cost = product.cost_price لحظة الحفظ (§3.2)
 *
 * الحذف:
 *   - المستقل (bill_id = null): يعكس الأثر بالضبط، ويُرفض إن أصبح المخزون سالباً.
 *   - القديم (bill_id غير null): يحتفظ بمنطق العكس السابق (حسب نوع الفاتورة الأم وطريقة الاسترجاع).
 *     الاسترجاع النقدي القديم لا يمسّ الرصيد؛ أثره على الصندوق مشتق داخل CashBoxRepository.
 *
 * ملاحظة: NotAvailableDeleteException هو الاستثناء المسجَّل في bootstrap/app.php الذي يُصيّر
 * مغلّف الخطأ (success=false + error_message + 422)، لذلك تُرمى عبره أخطاء العمل هنا.
 */
class BillReturnRepository
{
    /**
     * العلاقات اللازمة لـ BillReturnResource (§2.5).
     * المنتج والوحدة وجهة الاتصال تُحمَّل مع المحذوفة ناعماً حتى لا تختفي من المستندات القديمة.
     */
    public static function resourceRelations(): array
    {
        return [
            'contact' => function ($query) {
                $query->withTrashed();
            },
            'items',
            'items.product' => function ($query) {
                $query->withTrashed();
            },
            'items.product.unit' => function ($query) {
                $query->withTrashed();
            },
        ];
    }

    public function find(int $bill_return_id)
    {
        return BillReturn::query()
            ->where('store_id', JWTAuth::user()->id)
            ->find($bill_return_id);
    }

    public function create(array $data): BillReturn
    {
        return DB::transaction(function () use ($data) {
            $store_id = JWTAuth::user()->id;

            $contact = Contact::query()->find($data['contact_id']);
            if ($contact == null || $contact->store_id != $store_id) {
                throw new NotAvailableDeleteException('جهة الاتصال غير موجودة');
            }

            if ($contact->type != ContactType::CUSTOMER->value
                && $contact->type != ContactType::BOTH->value) {
                throw new NotAvailableDeleteException('المرتجع متاح للزبائن فقط');
            }

            $productRepository = app(ProductRepository::class);

            // نسخة واحدة لكل منتج حتى تتراكم التحديثات إن تكرر المنتج في أكثر من سطر
            $products = [];
            $lines = [];
            $total_value = 0;
            foreach ($data['items'] as $item) {
                $product_id = (int) $item['product_id'];
                $quantity = (int) $item['quantity'];
                $price = (float) $item['price'];

                if (!isset($products[$product_id])) {
                    $product = $productRepository->find($product_id);
                    if ($product == null || $product->store_id != $store_id) {
                        throw new NotAvailableDeleteException('أحد المنتجات المختارة غير موجود');
                    }
                    $products[$product_id] = $product;
                }

                $lines[] = [
                    'product_id' => $product_id,
                    'quantity' => $quantity,
                    'price' => $price,
                ];
                $total_value += $quantity * $price;
            }

            $billReturn = BillReturn::create([
                'bill_id' => null,
                'contact_id' => $contact->id,
                'total_value' => $total_value,
                'refund_method' => RefundMethod::BALANCE->value,
                'note' => $data['note'] ?? null,
                'created_at' => $data['created_at'],
                'store_id' => $store_id,
            ]);

            foreach ($lines as $line) {
                $product = $products[$line['product_id']];

                BillReturnItem::create([
                    'bill_return_id' => $billReturn->id,
                    'product_id' => $line['product_id'],
                    'quantity' => $line['quantity'],
                    'price' => $line['price'],
                    // تكلفة الوحدة لحظة الحفظ (§3.2) — تُقرأ قبل أي تعديل على المنتج
                    'cost' => $product->cost_price !== null ? (float) $product->cost_price : null,
                    'created_at' => $data['created_at'],
                    'store_id' => $store_id,
                ]);

                // البضاعة ترجع للمخزن
                $productRepository->update_quantity($line['quantity'], $product);
            }

            // مرتجع الزبون: debts_value += total (ينقص ما عليه) — §0.1
            app(ContactRepository::class)->update_debts_value($total_value, $contact);

            return $billReturn->load(self::resourceRelations());
        });
    }

    public function delete(BillReturn $billReturn)
    {
        return DB::transaction(function () use ($billReturn) {
            if ($billReturn->store_id != JWTAuth::user()->id) {
                throw (new ModelNotFoundException())->setModel(BillReturn::class, [$billReturn->id]);
            }

            if ($billReturn->bill_id === null) {
                $this->reverseStandalone($billReturn);
            } else {
                $this->reverseLegacy($billReturn);
            }

            $billReturn->items()->delete();
            return $billReturn->delete();
        });
    }

    public function getAllBillReturns(array $filters)
    {
        $query = BillReturn::with(self::resourceRelations())
            ->where('store_id', JWTAuth::user()->id)
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc');

        if (!empty($filters['contact_id'])) {
            $query->where('contact_id', $filters['contact_id']);
        }

        if (!empty($filters['created_at_from'])) {
            $query->whereDate('created_at', '>=', $filters['created_at_from']);
        }

        if (!empty($filters['created_at_to'])) {
            $query->whereDate('created_at', '<=', $filters['created_at_to']);
        }

        return $query->get();
    }

    /* ------------------------------ أدوات داخلية ------------------------------ */

    /**
     * عكس أثر المرتجع المستقل: المخزون -= الكمية (مع رفض المخزون السالب)، والرصيد -= total_value.
     */
    private function reverseStandalone(BillReturn $billReturn): void
    {
        $productRepository = app(ProductRepository::class);

        // تجميع الكميات لكل منتج حتى يكون فحص الكفاية صحيحاً عند تكرار المنتج
        $quantities = [];
        foreach ($billReturn->items as $item) {
            $product_id = (int) $item->product_id;
            $quantities[$product_id] = ($quantities[$product_id] ?? 0) + (int) $item->quantity;
        }

        foreach ($quantities as $product_id => $quantity) {
            $product = $productRepository->find($product_id);
            if ($product == null) {
                // المنتج محذوف — لا يوجد مخزون لعكس أثره عليه
                continue;
            }

            if ($product->quantity < $quantity) {
                throw new NotAvailableDeleteException("الكمية الموجودة لديك من المنتج $product->name غير كافية من أجل حذف المرتجع");
            }
            $productRepository->update_quantity(-$quantity, $product);
        }

        $contact = $this->findContact($billReturn->contact_id);
        if ($contact != null) {
            app(ContactRepository::class)->update_debts_value(-($billReturn->total_value), $contact);
        }
    }

    /**
     * عكس أثر المرتجع القديم المربوط بفاتورة (منطق الإصدار السابق كما هو).
     */
    private function reverseLegacy(BillReturn $billReturn): void
    {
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

        $this->reverseLegacyBalanceEffect($billReturn, $bill);
    }

    /**
     * عكس أثر المرتجع القديم على الرصيد.
     * الاسترجاع النقدي لا يمسّ الرصيد إطلاقاً — أثره على الصندوق مشتق داخل CashBoxRepository.
     */
    private function reverseLegacyBalanceEffect(BillReturn $billReturn, Bill $bill): void
    {
        if ($billReturn->refund_method != RefundMethod::BALANCE->value) {
            return;
        }

        if ($bill->type != BillType::PRIVATE_CUSTOMER->value
            && $bill->type != BillType::SUPPLIER->value) {
            return;
        }

        $contact = $this->findContact($billReturn->contact_id);
        if ($contact == null) {
            return;
        }

        // كان الأثر: زبون خاص += total_value | مورد -= total_value — والعكس بالإشارة المقابلة
        $value = $bill->type == BillType::PRIVATE_CUSTOMER->value
            ? -($billReturn->total_value)
            : $billReturn->total_value;

        app(ContactRepository::class)->update_debts_value($value, $contact);
    }

    /**
     * جهة اتصال المرتجع (مع المحذوفة ناعماً حتى يبقى الرصيد متسقاً)، أو null.
     */
    private function findContact($contact_id): ?Contact
    {
        if (empty($contact_id)) {
            return null;
        }

        return Contact::withTrashed()
            ->where('store_id', JWTAuth::user()->id)
            ->find($contact_id);
    }
}
