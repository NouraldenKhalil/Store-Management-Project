<?php

namespace App\Repositories;

use App\Models\Expense;
use Tymon\JWTAuth\Facades\JWTAuth;

class ExpenseRepository
{
    public function find(int $expense_id): Expense
    {
        return Expense::find($expense_id);
    }

    public function create(array $data)
    {
        $data['store_id'] = JWTAuth::user()->id;
        return Expense::create($data);
    }

    public function getAllExpenses(array $filters)
    {
        $query = Expense::query()
            ->where('store_id', JWTAuth::user()->id);

        if (!empty($filters['created_at_from'])) {
            $query->where('created_at', '>=', $filters['created_at_from']);
        }

        if (!empty($filters['created_at_to'])) {
            $query->where('created_at', '<=', $filters['created_at_to']);
        }

        return $query->orderBy('created_at', 'desc')->get();
    }

    public function delete(Expense $expense)
    {
        // الحذف مقيّد بالمتجر الحالي حتى لا يُحذف مصروف يعود لمتجر آخر
        return Expense::query()
            ->where('store_id', JWTAuth::user()->id)
            ->whereKey($expense->id)
            ->delete();
    }
}
