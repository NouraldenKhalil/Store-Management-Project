<?php

namespace App\Repositories;

use App\enums\BillType;
use App\enums\PaymentDirection;
use App\Exceptions\NotAvailableDeleteException;
use App\Models\Bill;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Tymon\JWTAuth\Facades\JWTAuth;

class BillRepository
{
    public function create(array $data)
    {
        return DB::transaction(function () use ($data) {
            $data['store_id'] = JWTAuth::user()->id;
            $totalValue = $this->calculateTotalValue($data['items']);

            $bill = Bill::create([
                'contact_id' => $data['contact_id'] ?? null,
                'type' => $data['type'],
                'total_value' => $totalValue,
                'created_at' => $data['created_at'],
                'store_id' => $data['store_id'],
            ]);

            $billItemRepository = app(BillItemRepository::class);
            foreach ($data['items'] as $itemData) {
                $billItemRepository->create([
                    'bill_id' => $bill->id,
                    'product_id' => $itemData['product_id'],
                    'quantity' => $itemData['quantity'],
                    'price' => $itemData['price'],
                ]);

                $productRepository = app(ProductRepository::class);
                $product = $productRepository->find($itemData['product_id']);
                if ($bill->type == BillType::SUPPLIER->value) {
                    $productRepository->update_quantity($itemData['quantity'], $product);
                } else {
                    $productRepository->update_quantity(-($itemData['quantity']), $product);
                }
            }

            if ($data['paid'] == 0) {
                if ($bill->type == BillType::SUPPLIER->value) {
                    $contactRepository = app(ContactRepository::class);
                    $contact = $contactRepository->find($data['contact_id']);
                    $contactRepository->update_debts_value($totalValue, $contact);
                } else if ($bill->type == BillType::PRIVATE_CUSTOMER->value) {
                    $contactRepository = app(ContactRepository::class);
                    $contact = $contactRepository->find($data['contact_id']);
                    $contactRepository->update_debts_value(-$totalValue, $contact);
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

    private function calculateTotalValue(array $items)
    {
        $totalValue = 0;
        foreach ($items as $item) {
            $totalValue += $item['quantity'] * $item['price'];
        }
        return $totalValue;
    }

    public function update(array $data, Bill $bill)
    {
        return $bill->update($data);
    }

    public function delete($money_recovery, Bill $bill)
    {
        return DB::transaction(function () use ($bill, $money_recovery) {
            $bill_value = $bill->total_value;
            $contact_id = $bill->contact_id;
            if ($money_recovery == 1 && $bill->type == BillType::SUPPLIER->value) {
                $contactRepository = app(ContactRepository::class);
                $contact = $contactRepository->find($contact_id);
                $contactRepository->update_debts_value(-($bill_value), $contact);

                $items = $bill->bill_items;
                $productRepository = app(ProductRepository::class);
                foreach ($items as $item) {
                    $product = $productRepository->find($item->product_id);
                    if ($product->quantity < $item->quantity) {
                        throw new NotAvailableDeleteException("الكمية الموجودة لديك من المنتج $product->name غير كافية من أجل استرجاعها للمورد");
                    }
                    $productRepository->update_quantity(-($item->quantity), $product);
                }
            } else if ($money_recovery == 1 && $bill->type == BillType::PRIVATE_CUSTOMER->value) {
                $contactRepository = app(ContactRepository::class);
                $contact = $contactRepository->find($contact_id);
                $contactRepository->update_debts_value($bill_value, $contact);

                $items = $bill->bill_items;
                $productRepository = app(ProductRepository::class);
                foreach ($items as $item) {
                    $product = $productRepository->find($item->product_id);
                    $productRepository->update_quantity($item->quantity, $product);
                }
            } else if ($money_recovery == 1 && $bill->type == BillType::PUBLIC_CUSTOMER->value) {
                $items = $bill->bill_items;
                $productRepository = app(ProductRepository::class);
                foreach ($items as $item) {
                    $product = $productRepository->find($item->product_id);
                    $productRepository->update_quantity($item->quantity, $product);
                }
            }
            $bill->delete();
        });
    }

    public function getAllBills(array $filters)
    {
        if (!empty($filters['contact_id'])) {
            $contact = app(ContactRepository::class)->find($filters['contact_id']);
            $query = $contact->bills()
                ->with(['contact'])
                ->orderBy('created_at', 'desc');;
        } else {
            $query = Bill::with(['contact'])
                ->orderBy('created_at', 'desc');
        }

        $query->where('store_id', JWTAuth::user()->id);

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
}
