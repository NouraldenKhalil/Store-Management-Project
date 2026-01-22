<?php

namespace App\Repositories;

use App\Models\Bill_item;

class BillItemRepository
{
    public function create(array $data)
    {
        return Bill_item::create($data);
    }

    public function update(array $data, Bill_item $bill_item) {
        return $bill_item->update($data);
    }

    public function delete(Bill_item $bill_item) {
        return $bill_item->delete();
    }
}
