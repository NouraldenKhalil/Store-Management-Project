<?php

namespace App\Repositories;

use App\enums\BillType;
use App\enums\PaymentDirection;
use App\Exceptions\NotAvailableDeleteException;
use App\Models\Bill;
use App\Models\Contact;
use App\Models\Payment;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * قواعد الفاتورة (مواصفات 1.3.0، مع قاعدة التكلفة الجديدة من 1.4.0):
 *
 * مجموع السطر (§0.3): quantity × price − discount · total_value = Σ مجموع السطور.
 *
 * التكلفة (§2 من مواصفات 1.4):
 *   سطر شراء (مورد)  → bill_items.cost = null، و products.cost_price يُعاد حسابه من قاعدة البيانات
 *                      بعد كتابة/حذف السطور: صافي سعر الوحدة في أحدث سطر شراء باقٍ للمنتج
 *                      (ProductRepository::refreshCostFromLastPurchase)
 *   سطر بيع (زبون)   → bill_items.cost = products.cost_price لحظة الحفظ
 *
 * الرصيد (§0.1): غير مدفوعة: مورد += total · زبون خاص −= total · زبون عام لا شيء.
 *                 مدفوعة: لا أثر على الرصيد، تُنشأ دفعة مرتبطة بـ bill_id بدلاً من ذلك.
 *
 * NotAvailableDeleteException هو الاستثناء المسجَّل في bootstrap/app.php الذي يُصيّر
 * مغلّف الخطأ (success=false + error_message + 422)، لذلك تُرمى عبره أخطاء العمل هنا.
 */
class BillRepository
{
    public function create(array $data)
    {
        return DB::transaction(function () use ($data) {
            $data['store_id'] = JWTAuth::user()->id;
            $lines = $this->normalizeLines($data['items']);
            $totalValue = $this->calculateTotalValue($lines);
            $isSupplier = $data['type'] == BillType::SUPPLIER->value;

            $bill = Bill::create([
                'contact_id' => $data['contact_id'] ?? null,
                'type' => $data['type'],
                'total_value' => $totalValue,
                'note' => $data['note'] ?? null,
                'created_at' => $data['created_at'],
                'store_id' => $data['store_id'],
            ]);

            $billItemRepository = app(BillItemRepository::class);
            $productRepository = app(ProductRepository::class);
            $purchasedProductIds = [];
            foreach ($lines as $line) {
                $product = $this->lockProduct($productRepository, $line['product_id']);

                if ($isSupplier) {
                    // §2.2: التكلفة تُحسب بعد كتابة السطور، لا من السطر نفسه
                    $purchasedProductIds[$line['product_id']] = true;
                    $cost = null;
                } else {
                    $cost = (float) ($product->cost_price ?? 0);
                }

                $billItemRepository->create([
                    'bill_id' => $bill->id,
                    'product_id' => $line['product_id'],
                    'quantity' => $line['quantity'],
                    'price' => $line['price'],
                    'discount' => $line['discount'],
                    'cost' => $cost,
                ]);

                $productRepository->update_quantity(
                    $isSupplier ? $line['quantity'] : -$line['quantity'],
                    $product
                );
            }

            // §2.2: بعد كتابة كل السطور — التكلفة تُقرأ من القاعدة لكل منتج اشتُري
            $this->refreshPurchaseCosts($productRepository, array_keys($purchasedProductIds));

            if ($data['paid'] == 0) {
                if ($bill->type == BillType::SUPPLIER->value) {
                    $this->adjustContactBalance($data['contact_id'] ?? null, $totalValue);
                } else if ($bill->type == BillType::PRIVATE_CUSTOMER->value) {
                    $this->adjustContactBalance($data['contact_id'] ?? null, -$totalValue);
                }
            } else if ($bill->type != BillType::PUBLIC_CUSTOMER->value) {
                // فاتورة الزبون العام لا تُنشئ سجل دفعة أبداً (تُحتسب في الصندوق من جدول الفواتير)
                $paymentData = [
                    'contact_id' => $data['contact_id'],
                    'bill_id' => $bill->id,
                    'value' => $totalValue,
                    'direction' => $bill->type == BillType::SUPPLIER->value
                        ? PaymentDirection::OUT->value
                        : PaymentDirection::IN->value,
                    'created_at' => $data['created_at'],
                    'store_id' => $data['store_id'],
                ];
                Payment::create($paymentData);
            }

            return $bill->load('bill_items');
        });
    }

    /**
     * تعديل الفاتورة (§3.3). النوع وجهة الاتصال وحالة الدفع ثابتة.
     *
     * 1. تجميع الكميات القديمة والجديدة لكل منتج.
     * 2. المخزون: بيع stock += old − new · مورد stock += new − old، ورفض أي إنقاص يجعل المخزون سالباً.
     * 3. التكلفة: بيع → المنتج الموجود سابقاً يحتفظ بتكلفته القديمة · مورد → تُعاد بعد استبدال السطور (§2.2).
     * 4. استبدال السطور.
     * 5. المال: دفعة مرتبطة → تحديث قيمتها وتاريخها بلا مسّ الرصيد، وإلا فرق المجموع على الرصيد حسب النوع.
     * 6. تحديث total_value و created_at و note.
     */
    public function update(array $data, Bill $bill)
    {
        return DB::transaction(function () use ($data, $bill) {
            // إعادة القراءة مع قفل الصف: تعديلان متزامنان لنفس الفاتورة يُنفَّذان بالتتابع
            $bill = Bill::query()->lockForUpdate()->findOrFail($bill->getKey());
            $isSupplier = $bill->type == BillType::SUPPLIER->value;
            $oldTotal = (float) $bill->total_value;

            // (1) الكميات القديمة + التكلفة القديمة لكل منتج
            $oldQty = [];
            $oldCost = [];
            foreach ($bill->bill_items()->get() as $item) {
                $productId = (int) $item->product_id;
                $oldQty[$productId] = ($oldQty[$productId] ?? 0) + (int) $item->quantity;
                if ($item->cost !== null && !array_key_exists($productId, $oldCost)) {
                    $oldCost[$productId] = (float) $item->cost;
                }
            }

            $lines = $this->normalizeLines($data['items']);
            $newTotal = $this->calculateTotalValue($lines);
            $newQty = [];
            foreach ($lines as $line) {
                $productId = $line['product_id'];
                $newQty[$productId] = ($newQty[$productId] ?? 0) + $line['quantity'];
            }

            // (2) المخزون — بترتيب ثابت للمعرّفات لتفادي تعارض الأقفال
            $productIds = array_unique(array_merge(array_keys($oldQty), array_keys($newQty)));
            sort($productIds);

            $productRepository = app(ProductRepository::class);
            $products = [];
            foreach ($productIds as $productId) {
                $product = $this->lockProduct($productRepository, $productId);

                $old = $oldQty[$productId] ?? 0;
                $new = $newQty[$productId] ?? 0;

                // منتج محذوف ناعماً مسموح فقط إن كان موجوداً في الفاتورة أصلاً
                if ($product->trashed() && $old == 0 && $new > 0) {
                    throw new NotAvailableDeleteException("المنتج {$product->name} محذوف ولا يمكن إضافته إلى الفاتورة");
                }

                $stockDelta = $isSupplier ? $new - $old : $old - $new;

                if ($stockDelta < 0 && $product->quantity + $stockDelta < 0) {
                    throw new NotAvailableDeleteException("الكمية الموجودة لديك من المنتج {$product->name} غير كافية");
                }

                if ($stockDelta != 0) {
                    $productRepository->update_quantity($stockDelta, $product);
                }

                $products[$productId] = $product;
            }

            // (4) استبدال السطور
            $billItemRepository = app(BillItemRepository::class);
            $billItemRepository->deleteByBill($bill);
            foreach ($lines as $line) {
                $productId = $line['product_id'];
                if ($isSupplier) {
                    $cost = null;
                } else if (array_key_exists($productId, $oldCost)) {
                    $cost = $oldCost[$productId];
                } else {
                    $cost = (float) ($products[$productId]->cost_price ?? 0);
                }

                $billItemRepository->create([
                    'bill_id' => $bill->id,
                    'product_id' => $productId,
                    'quantity' => $line['quantity'],
                    'price' => $line['price'],
                    'discount' => $line['discount'],
                    'cost' => $cost,
                ]);
            }

            // §2.2: بعد استبدال السطور — لكل منتج تأثّر (اتحاد القديم والجديد)
            if ($isSupplier) {
                $this->refreshPurchaseCosts($productRepository, $productIds);
            }

            // (5) المال
            $payment = $bill->payment()->lockForUpdate()->first();
            if ($payment !== null) {
                // فاتورة مدفوعة: الرصيد لم يتأثر عند إنشائها، فتُعدَّل الدفعة فقط
                $payment->update([
                    'value' => $newTotal,
                    'created_at' => $data['created_at'],
                ]);
            } else {
                $difference = $newTotal - $oldTotal;
                if ($difference != 0) {
                    if ($bill->type == BillType::PRIVATE_CUSTOMER->value) {
                        $this->adjustContactBalance($bill->contact_id, -$difference);
                    } else if ($bill->type == BillType::SUPPLIER->value) {
                        $this->adjustContactBalance($bill->contact_id, $difference);
                    }
                }
            }

            // (6) الفاتورة نفسها
            $billData = [
                'total_value' => $newTotal,
                'created_at' => $data['created_at'],
            ];
            if (array_key_exists('note', $data)) {
                $billData['note'] = $data['note'];
            }
            $bill->update($billData);

            return $bill->load('bill_items');
        });
    }

    public function updateNote(?string $note, Bill $bill)
    {
        return $bill->update(['note' => $note]);
    }

    public function delete($money_recovery, Bill $bill)
    {
        return DB::transaction(function () use ($bill, $money_recovery) {
            // إعادة القراءة مع القفل: قيم حديثة للمجموع والسطور حتى لو كان النموذج الممرَّر قديماً
            $bill = Bill::query()->lockForUpdate()->findOrFail($bill->getKey());
            $bill_value = (float) $bill->total_value;
            $contact_id = $bill->contact_id;

            // §3.4: الفاتورة المدفوعة لم تغيّر الرصيد عند إنشائها — لا يُعدَّل الرصيد عند حذفها.
            // (دفعتها المرتبطة تُحذف تلقائياً بالـ cascade)
            $hasLinkedPayment = $bill->payment()->exists();

            $productRepository = app(ProductRepository::class);

            // §2.2: معرّفات منتجات الشراء تُقرأ قبل الحذف (السطور تُحذف بالـ cascade مع الفاتورة)،
            // ثم تُعاد التكلفة بعده — فتعود إلى الشراء الأسبق الباقي، مهما كانت قيمة money_recovery.
            $purchasedProductIds = [];
            if ($bill->type == BillType::SUPPLIER->value) {
                foreach ($bill->bill_items()->get() as $item) {
                    $purchasedProductIds[(int) $item->product_id] = true;
                }
            }

            if ($money_recovery == 1) {
                $quantities = [];
                foreach ($bill->bill_items()->get() as $item) {
                    $productId = (int) $item->product_id;
                    $quantities[$productId] = ($quantities[$productId] ?? 0) + (int) $item->quantity;
                }
                ksort($quantities);

                if ($bill->type == BillType::SUPPLIER->value) {
                    if (!$hasLinkedPayment) {
                        $this->adjustContactBalance($contact_id, -$bill_value);
                    }

                    foreach ($quantities as $productId => $quantity) {
                        $product = $productRepository->findForStockUpdate($productId);
                        if ($product == null) {
                            continue;
                        }
                        if ($product->quantity < $quantity) {
                            throw new NotAvailableDeleteException("الكمية الموجودة لديك من المنتج $product->name غير كافية من أجل استرجاعها للمورد");
                        }
                        $productRepository->update_quantity(-$quantity, $product);
                    }
                } else {
                    if ($bill->type == BillType::PRIVATE_CUSTOMER->value && !$hasLinkedPayment) {
                        $this->adjustContactBalance($contact_id, $bill_value);
                    }

                    foreach ($quantities as $productId => $quantity) {
                        $product = $productRepository->findForStockUpdate($productId);
                        if ($product == null) {
                            continue;
                        }
                        $productRepository->update_quantity($quantity, $product);
                    }
                }
            }
            $bill->delete();

            $this->refreshPurchaseCosts($productRepository, array_keys($purchasedProductIds));
        });
    }

    public function getAllBills(array $filters)
    {
        $query = Bill::with(['contact'])
            ->withExists('payment')
            ->where('store_id', JWTAuth::user()->id)
            ->orderBy('created_at', 'desc');

        if (!empty($filters['contact_id'])) {
            $query->where('contact_id', $filters['contact_id']);
        }

        if (!empty($filters['type'])) {
            $query->where('type', $filters['type']);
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
     * توحيد السطور: الأنواع، والحسم (افتراضي 0، يُقصّ ضمن [0, الكمية × السعر])، ومجموع السطر.
     *
     * @return array<int, array{product_id:int, quantity:int, price:float, discount:float, total:float}>
     */
    private function normalizeLines(array $items): array
    {
        $lines = [];
        foreach ($items as $item) {
            $quantity = (int) $item['quantity'];
            $price = (float) $item['price'];
            $gross = $quantity * $price;
            $discount = min(max((float) ($item['discount'] ?? 0), 0.0), max($gross, 0.0));

            $lines[] = [
                'product_id' => (int) $item['product_id'],
                'quantity' => $quantity,
                'price' => $price,
                'discount' => $discount,
                'total' => $gross - $discount,
            ];
        }
        return $lines;
    }

    /**
     * إعادة حساب سعر التكلفة لكل منتج تأثّر بفاتورة مورد (§2.2).
     * تُستدعى **بعد** كتابة أو حذف سطور الفاتورة، وبترتيب ثابت للمعرّفات.
     *
     * @param array<int, int|string> $productIds
     */
    private function refreshPurchaseCosts(ProductRepository $productRepository, array $productIds): void
    {
        $productIds = array_unique(array_map('intval', $productIds));
        sort($productIds);

        foreach ($productIds as $productId) {
            $productRepository->refreshCostFromLastPurchase($productId);
        }
    }

    private function calculateTotalValue(array $lines): float
    {
        $totalValue = 0.0;
        foreach ($lines as $line) {
            $totalValue += $line['total'];
        }
        return $totalValue;
    }

    private function lockProduct(ProductRepository $productRepository, int $productId): Product
    {
        $product = $productRepository->findForStockUpdate($productId);
        if ($product === null) {
            throw new NotAvailableDeleteException('أحد المنتجات المختارة غير موجود');
        }
        return $product;
    }

    /**
     * يضيف $value إلى debts_value لجهة الاتصال (الإشارة وفق §0.1) مع قفل الصف.
     * يشمل جهة الاتصال المحذوفة ناعماً حتى لا يضيع أثر فواتيرها القديمة.
     */
    private function adjustContactBalance(?int $contactId, float $value): void
    {
        if (empty($contactId) || $value == 0.0) {
            return;
        }
        $contact = Contact::withTrashed()->lockForUpdate()->find($contactId);
        if ($contact === null) {
            return;
        }
        app(ContactRepository::class)->update_debts_value($value, $contact);
    }
}
