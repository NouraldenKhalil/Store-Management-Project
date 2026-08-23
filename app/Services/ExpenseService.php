<?php

namespace App\Services;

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
        $this->expenseRepository->create($inputs);
        return $this->sendResponse([], 'تم إضافة المصروف بنجاح', 201);
    }

    public function deleteExpense(Expense $expense)
    {
        $this->expenseRepository->delete($expense);
        return $this->sendResponse([], 'تم حذف المصروف بنجاح');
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
