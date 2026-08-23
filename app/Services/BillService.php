<?php

namespace App\Services;

use App\Http\Resources\BillResource;
use App\Models\Bill;
use App\Repositories\BillRepository;
use App\Traits\ApiResponseTrait;

class BillService
{
    use ApiResponseTrait;

    private BillRepository $billRepository;

    public function __construct(BillRepository $billRepository)
    {
        $this->billRepository = $billRepository;
    }

    public function getBills(array $inputs)
    {
        $paginatedData = $this->billRepository->getAllBills($inputs);
        $data = [
            'bills' => BillResource::collection($paginatedData),
        ];
        return $this->sendResponse(
            $data,
            'تم الحصول على البيانات بنجاح'
        );
    }

    public function getBill(Bill $bill) {
        $bill->load([
            'contact',
            'bill_items',
            'bill_items.product',
            'bill_items.product.category',
            'bill_items.product.unit',
            // المرتجعات (§3.5) — يعتمد عليها BillResource في بناء returned_quantities
            'returns' => function ($query) {
                $query->orderBy('created_at', 'desc');
            },
            'returns.contact',
            'returns.items',
            'returns.items.product',
        ]);

        $data = [
            'bill' => BillResource::make($bill),
        ];
        return $this->sendResponse($data, 'تم الحصول على تفاصيل الفاتورة');
    }

    public function storeBill(array $inputs) {
        $this->billRepository->create($inputs);
        return $this->sendResponse([], 'تم إضافة الفاتورة بنجاح', 201);
    }
    public function updateNote(array $inputs, Bill $bill)
    {
        $this->billRepository->update(['note' => $inputs['note'] ?? null], $bill);
        return $this->sendResponse([], 'تم تحديث ملاحظة الفاتورة');
    }

 public function deleteBill(array $inputs, Bill $bill)
    {
        $this->billRepository->delete($inputs['money_recovery'], $bill);
        return $this->sendResponse([], 'تم حذف الفاتورة بنجاح');
    }



}
