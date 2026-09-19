<?php

namespace App\Repositories;

use App\enums\ExpenseKind;
use App\Models\Expense;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * حركات الخروج اليدوية من الصندوق: المصروف (kind = 'مصروف') والسحب (kind = 'سحب').
 * السحب خروج من الصندوق لكنه ليس مصروفاً — لا يُطرح من الأرباح.
 */
class ExpenseRepository
{
    /**
     * يعيد الحركة فقط إن كانت تعود للمتجر الحالي، وإلا null.
     */
    public function find(int $expense_id): ?Expense
    {
        return Expense::query()
            ->where('store_id', JWTAuth::user()->id)
            ->whereKey($expense_id)
            ->first();
    }

    public function create(array $data)
    {
        $data['store_id'] = JWTAuth::user()->id;
        $data['kind'] = $data['kind'] ?? ExpenseKind::EXPENSE->value;
        return Expense::create($data);
    }

    /**
     * تعديل القيمة والملاحظة والتاريخ فقط — النوع (kind) غير قابل للتعديل.
     * يعيد الحركة بعد التعديل، أو null إن لم تكن تعود للمتجر الحالي.
     */
    public function update(Expense $expense, array $data): ?Expense
    {
        $owned = $this->find($expense->id);
        if ($owned === null) {
            return null;
        }

        $owned->update([
            'value' => $data['value'],
            'note' => $data['note'] ?? null,
            'created_at' => $data['created_at'],
        ]);

        return $owned;
    }

    public function getAllExpenses(array $filters)
    {
        $query = Expense::query()
            ->where('store_id', JWTAuth::user()->id);

        if (!empty($filters['kind'])) {
            $query->where('kind', $filters['kind']);
        }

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
