<?php

namespace App\Http\Controllers;

use App\Http\Requests\CashBox\CloseCashBoxRequest;
use App\Http\Requests\CashBox\GetCashBoxRequest;
use App\Models\CashBoxClosing;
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

    public function closings()
    {
        return $this->cashBoxService->listClosings();
    }

    public function close(CloseCashBoxRequest $request)
    {
        return $this->cashBoxService->close($request->validated());
    }

    public function showClosing(CashBoxClosing $closing)
    {
        return $this->cashBoxService->showClosing($closing);
    }
}
