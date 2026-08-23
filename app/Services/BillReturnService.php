<?php

namespace App\Services;

use App\Http\Resources\BillReturnResource;
use App\Models\Bill;
use App\Models\BillReturn;
use App\Repositories\BillReturnRepository;
use App\Traits\ApiResponseTrait;

class BillReturnService
{
    use ApiResponseTrait;

    private BillReturnRepository $billReturnRepository;

    public function __construct(BillReturnRepository $billReturnRepository)
    {
        $this->billReturnRepository = $billReturnRepository;
    }

    public function getBillReturns(array $inputs)
    {
        $billReturns = $this->billReturnRepository->getAllBillReturns($inputs);
        $data = [
            'bill_returns' => BillReturnResource::collection($billReturns),
        ];
        return $this->sendResponse(
            $data,
            'تم الحصول على البيانات بنجاح'
        );
    }

    public function storeBillReturn(array $inputs, Bill $bill)
    {
        $this->billReturnRepository->create($inputs, $bill);
        return $this->sendResponse([], 'تم تسجيل المرتجع بنجاح', 201);
    }

    public function deleteBillReturn(BillReturn $billReturn)
    {
        $this->billReturnRepository->delete($billReturn);
        return $this->sendResponse([], 'تم حذف المرتجع بنجاح');
    }
}
