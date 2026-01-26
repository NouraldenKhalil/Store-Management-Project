<?php

namespace App\Repositories;

use App\enums\BillType;
use App\Models\Bill;
use Illuminate\Support\Facades\DB;

class BillRepository
{
    public function create(array $data)
    {
        return DB::transaction(function () use ($data) {
            $totalValue = $this->calculateTotalValue($data['items']);

            $bill = Bill::create([
                'contact_id' => $data['contact_id'] ?? null,
                'type' => $data['type'],
                'total_value' => $totalValue,
            ]);

            $billItemRepository = app(BillItemRepository::class);
            foreach ($data['items'] as $itemData) {
                $billItemRepository->create([
                    'bill_id' => $bill->id,
                    'product_id' => $itemData['product_id'],
                    'quantity' => $itemData['quantity'],
                    'price' => $itemData['price'],
                ]);
            }

            if ($bill->type == BillType::SUPPLIER->value) {
                $contactRepository = app(ContactRepository::class);
                $contact = $contactRepository->find($data['contact_id']);
                $contactRepository->update_debts_value($totalValue, $contact);
            } else if ($bill->type == BillType::PRIVATE_CUSTOMER->value) {
                $contactRepository = app(ContactRepository::class);
                $contact = $contactRepository->find($data['contact_id']);
                $contactRepository->update_debts_value(-($totalValue), $contact);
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
            $bill->delete();
            if ($money_recovery == 1 && $bill->type == BillType::SUPPLIER->value) {
                $contactRepository = app(ContactRepository::class);
                $contact = $contactRepository->find($contact_id);
                $contactRepository->update_debts_value(-($bill_value), $contact);
            } else if ($money_recovery == 1 && $bill->type == BillType::PRIVATE_CUSTOMER->value) {
                $contactRepository = app(ContactRepository::class);
                $contact = $contactRepository->find($contact_id);
                $contactRepository->update_debts_value($bill_value, $contact);
            }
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
