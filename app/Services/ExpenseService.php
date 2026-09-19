<?php

namespace App\Services;

use App\enums\ExpenseKind;
use App\Http\Resources\ExpenseResource;
use App\Models\Expense;
use App\Repositories\ExpenseRepository;
use App\Traits\ApiResponseTrait;
use Illuminate\Support\Carbon;

class ExpenseService
{
    use ApiResponseTrait;

    private ExpenseRepository $expenseRepository;

    public function __construct(ExpenseRepository $expenseRepository)
    {
        $this->expenseRepository = $expenseRepository;
    }

    public function getExpenses(array $inputs)
    {
        $filters = [];
        if (!empty($inputs['kind'])) {
            $filters['kind'] = $inputs['kind'];
        }
        if (isset($inputs['created_at_from'])) {
            $filters['created_at_from'] = Carbon::parse($inputs['created_at_from'])
                ->format('Y-m-d H:i:s');
        }
        if (isset($inputs['created_at_to'])) {
            $filters['created_at_to'] = $this->endOfPeriod($inputs['created_at_to']);
        }

        $expenses = $this->expenseRepository->getAllExpenses($filters);
        $data = [
            'expenses' => ExpenseResource::collection($expenses),
        ];
        return $this->sendResponse(
            $data,
            'تم الحصول على البيانات بنجاح'
        );
    }

    public function storeExpense(array $inputs)
    {
        $inputs['kind'] = $inputs['kind'] ?? ExpenseKind::EXPENSE->value;
        $this->expenseRepository->create($inputs);

        $message = $inputs['kind'] === ExpenseKind::WITHDRAWAL->value
            ? 'تم تسجيل السحب بنجاح'
            : 'تم إضافة المصروف بنجاح';
        return $this->sendResponse([], $message, 201);
    }

    /**
     * تعديل القيمة والملاحظة والتاريخ فقط. النوع (مصروف/سحب) ثابت بعد الإنشاء (§3.8).
     */
    public function updateExpense(array $inputs, Expense $expense)
    {
        $updated = $this->expenseRepository->update($expense, $inputs);
        if ($updated === null) {
            return $this->sendError('الحركة غير موجودة', 404);
        }
        return $this->sendResponse([], 'تم تعديل الحركة بنجاح');
    }

    public function deleteExpense(Expense $expense)
    {
        $deleted = $this->expenseRepository->delete($expense);
        if (!$deleted) {
            return $this->sendError('الحركة غير موجودة', 404);
        }

        $message = $expense->kind === ExpenseKind::WITHDRAWAL->value
            ? 'تم حذف السحب بنجاح'
            : 'تم حذف المصروف بنجاح';
        return $this->sendResponse([], $message);
    }

    /**
     * تاريخ نهاية الفترة: إذا وصل بلا وقت (منتصف الليل) يُعتبر نهاية اليوم
     * حتى لا تُستبعد حركات اليوم المختار عند اختيار فترة من منتقي التواريخ.
     */
    private function endOfPeriod(string $dateTime): string
    {
        $date = Carbon::parse($dateTime);
        if ($date->format('H:i:s') === '00:00:00') {
            $date = $date->endOfDay();
        }
        return $date->format('Y-m-d H:i:s');
    }
}
