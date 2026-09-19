<?php

namespace App\Services;

use App\Http\Resources\OpeningBalanceResource;
use App\Models\OpeningBalance;
use App\Repositories\OpeningBalanceRepository;
use App\Traits\ApiResponseTrait;
use Tymon\JWTAuth\Facades\JWTAuth;

class OpeningBalanceService
{
    use ApiResponseTrait;

    private OpeningBalanceRepository $openingBalanceRepository;

    public function __construct(OpeningBalanceRepository $openingBalanceRepository)
    {
        $this->openingBalanceRepository = $openingBalanceRepository;
    }

    public function getOpeningBalances(array $inputs)
    {
        $contact_id = isset($inputs['contact_id']) ? (int) $inputs['contact_id'] : null;
        $openingBalances = $this->openingBalanceRepository->getAll($contact_id);
        $data = [
            'opening_balances' => OpeningBalanceResource::collection($openingBalances),
        ];
        return $this->sendResponse(
            $data,
            'تم الحصول على البيانات بنجاح'
        );
    }

    public function storeOpeningBalance(array $inputs)
    {
        $this->openingBalanceRepository->create($inputs);
        return $this->sendResponse([], 'تم إضافة الرصيد السابق', 201);
    }

    public function deleteOpeningBalance(OpeningBalance $openingBalance)
    {
        // حماية إضافية فوق الـ global scope (§3.9)
        if ((int) $openingBalance->store_id !== (int) JWTAuth::user()->id) {
            return $this->sendError('الرصيد السابق غير موجود', 404);
        }

        $this->openingBalanceRepository->delete($openingBalance);
        return $this->sendResponse([], 'تم حذف الرصيد السابق');
    }
}
