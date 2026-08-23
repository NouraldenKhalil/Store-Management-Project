<?php

namespace App\Http\Controllers;

use App\Http\Requests\Expense\GetExpensesRequest;
use App\Http\Requests\Expense\StoreExpenseRequest;
use App\Models\Expense;
use App\Services\ExpenseService;

class ExpenseController extends Controller
{
    private ExpenseService $expenseService;

    public function __construct(ExpenseService $expenseService)
    {
        $this->expenseService = $expenseService;
    }

    public function index(GetExpensesRequest $request)
    {
        return $this->expenseService->getExpenses($request->validated());
    }

    public function store(StoreExpenseRequest $request)
    {
        return $this->expenseService->storeExpense($request->validated());
    }

    public function destroy(Expense $expense)
    {
        return $this->expenseService->deleteExpense($expense);
    }
}
