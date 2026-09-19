<?php

namespace App\Services;

use App\Http\Resources\BillReturnResource;
use App\Models\BillReturn;
use App\Repositories\BillReturnRepository;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Tymon\JWTAuth\Facades\JWTAuth;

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
            'returns' => BillReturnResource::collection($billReturns),
        ];
        return $this->sendResponse(
            $data,
            'تم الحصول على البيانات بنجاح'
        );
    }

    public function getBillReturn(BillReturn $billReturn)
    {
        $this->ensureOwned($billReturn);
        $billReturn->load(BillReturnRepository::resourceRelations());

        $data = [
            'return' => BillReturnResource::make($billReturn),
        ];
        return $this->sendResponse($data, 'تم الحصول على تفاصيل المرتجع');
    }

    public function storeBillReturn(array $inputs)
    {
        $this->billReturnRepository->create($inputs);
        return $this->sendResponse([], 'تم تسجيل المرتجع بنجاح', 201);
    }

    public function deleteBillReturn(BillReturn $billReturn)
    {
        $this->ensureOwned($billReturn);
        $this->billReturnRepository->delete($billReturn);
        return $this->sendResponse([], 'تم حذف المرتجع بنجاح');
    }

    /**
     * طبقة حماية إضافية فوق الـ global scope (§0.4): مرتجع متجر آخر → 404.
     */
    private function ensureOwned(BillReturn $billReturn): void
    {
        if ($billReturn->store_id != JWTAuth::user()->id) {
            throw (new ModelNotFoundException())->setModel(BillReturn::class, [$billReturn->id]);
        }
    }
}
