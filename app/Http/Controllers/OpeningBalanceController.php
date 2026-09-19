<?php

namespace App\Http\Controllers;

use App\Http\Requests\OpeningBalance\GetOpeningBalancesRequest;
use App\Http\Requests\OpeningBalance\StoreOpeningBalanceRequest;
use App\Models\OpeningBalance;
use App\Services\OpeningBalanceService;

class OpeningBalanceController extends Controller
{
    private OpeningBalanceService $openingBalanceService;

    public function __construct(OpeningBalanceService $openingBalanceService)
    {
        $this->openingBalanceService = $openingBalanceService;
    }

    public function index(GetOpeningBalancesRequest $request)
    {
        return $this->openingBalanceService->getOpeningBalances($request->validated());
    }

    public function store(StoreOpeningBalanceRequest $request)
    {
        return $this->openingBalanceService->storeOpeningBalance($request->validated());
    }

    public function destroy(OpeningBalance $openingBalance)
    {
        return $this->openingBalanceService->deleteOpeningBalance($openingBalance);
    }
}
