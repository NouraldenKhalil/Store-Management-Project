<?php

namespace App\Http\Controllers;

use App\Http\Requests\Bill\DeleteBillRequest;
use App\Http\Requests\Bill\EditBillRequest;
use App\Http\Requests\Bill\GetBillsRequest;
use App\Http\Requests\Bill\StoreBillRequest;
use App\Http\Requests\Bill\UpdateBillRequest;
use App\Models\Bill;
use App\Services\BillService;

class BillController extends Controller
{
    private BillService $billService;

    public function __construct(BillService $billService) {
        $this->billService = $billService;
    }

    public function index(GetBillsRequest $request) {
        return $this->billService->getBills($request->validated());
    }

    public function store(StoreBillRequest $request) {
        return $this->billService->storeBill($request->validated());
    }

    public function show(Bill $bill) {
        return $this->billService->getBill($bill);
    }

    public function update(EditBillRequest $request, Bill $bill) {
        return $this->billService->updateBill($request->validated(), $bill);
    }

    public function updateNote(UpdateBillRequest $request, Bill $bill) {
        return $this->billService->updateNote($request->validated(), $bill);
    }

    public function destroy(DeleteBillRequest $request, Bill $bill) {
        return $this->billService->deleteBill($request->validated(), $bill);
    }
}
