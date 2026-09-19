<?php

namespace App\Http\Controllers;

use App\Http\Requests\BillReturn\GetBillReturnsRequest;
use App\Http\Requests\BillReturn\StoreBillReturnRequest;
use App\Models\BillReturn;
use App\Services\BillReturnService;

class BillReturnController extends Controller
{
    private BillReturnService $billReturnService;

    public function __construct(BillReturnService $billReturnService)
    {
        $this->billReturnService = $billReturnService;
    }

    public function index(GetBillReturnsRequest $request)
    {
        return $this->billReturnService->getBillReturns($request->validated());
    }

    public function store(StoreBillReturnRequest $request)
    {
        return $this->billReturnService->storeBillReturn($request->validated());
    }

    public function show(BillReturn $billReturn)
    {
        return $this->billReturnService->getBillReturn($billReturn);
    }

    public function destroy(BillReturn $billReturn)
    {
        return $this->billReturnService->deleteBillReturn($billReturn);
    }
}
