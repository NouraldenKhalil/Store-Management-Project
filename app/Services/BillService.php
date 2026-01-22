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
        $paginatedData = $this->billRepository->getPaginatedData($inputs);
        $data = [
            'bills' => BillResource::collection($paginatedData),
            'nextPageUrl' => $paginatedData->nextPageUrl(),
            'previousPageUrl' => $paginatedData->previousPageUrl(),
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
            'bill_items.product.unit'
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


}
