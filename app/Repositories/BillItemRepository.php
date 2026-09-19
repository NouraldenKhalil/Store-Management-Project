<?php

namespace App\Repositories;

use App\Models\Bill;
use App\Models\Bill_item;
use Tymon\JWTAuth\Facades\JWTAuth;

class BillItemRepository
{
    public function create(array $data)
    {
        $data['store_id'] = JWTAuth::user()->id;
        return Bill_item::create($data);
    }

    public function update(array $data, Bill_item $bill_item) {
        return $bill_item->update($data);
    }

    public function delete(Bill_item $bill_item) {
        return $bill_item->delete();
    }

    /**
     * حذف كل سطور الفاتورة (يُستعمل عند تعديلها: تُحذف السطور القديمة وتُدرج الجديدة).
     */
    public function deleteByBill(Bill $bill)
    {
        return $bill->bill_items()->delete();
    }
}
