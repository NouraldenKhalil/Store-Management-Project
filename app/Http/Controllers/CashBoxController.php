<?php

namespace App\Http\Controllers;

use App\Http\Requests\CashBox\GetCashBoxRequest;
use App\Services\CashBoxService;

class CashBoxController extends Controller
{
    private CashBoxService $cashBoxService;

    public function __construct(CashBoxService $cashBoxService)
    {
        $this->cashBoxService = $cashBoxService;
    }

    public function index(GetCashBoxRequest $request)
    {
        return $this->cashBoxService->getCashBox($request->validated());
    }
}
