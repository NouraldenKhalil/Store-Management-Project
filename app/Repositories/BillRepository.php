<?php

namespace App\Repositories;

use App\Models\Bill;

class BillRepository
{
    public function create(array $data)
    {
        return Bill::create($data);
    }

    public function update(array $data, Bill $bill) {
        return $bill->update($data);
    }

    public function delete(Bill $bill) {
        return $bill->delete();
    }

    public function getPaginatedData(array $filters, $numberPerPage = 10)
    {
        $query = Bill::with(['contact'])
            ->orderBy('created_at', 'desc');

        if (!empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['created_at_from'])) {
            $query->whereDate('created_at', '>=', $filters['created_at_from']);
        }

        if (!empty($filters['created_at_to'])) {
            $query->whereDate('created_at', '<=', $filters['created_at_to']);
        }

        return $query->cursorPaginate($numberPerPage)
            ->withQueryString();
    }
}
