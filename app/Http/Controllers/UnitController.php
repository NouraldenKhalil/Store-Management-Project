<?php

namespace App\Http\Controllers;

use App\Http\Requests\Unit\SearchUnitRequest;
use App\Http\Requests\Unit\StoreUnitRequest;
use App\Http\Requests\Unit\UpdateUnitRequest;
use App\Models\Unit;
use App\Services\UnitService;

class UnitController extends Controller
{
    private UnitService $unitService;

    public function __construct(UnitService $unitService) {
        $this->unitService = $unitService;
    }

    public function index() {
        return $this->unitService->getUnits();
    }

    public function search(SearchUnitRequest $request){
        return $this->unitService->searchUnits($request->validated());
    }

    public function store(StoreUnitRequest $request) {
        return $this->unitService->storeUnit($request->validated());
    }

    public function update(UpdateUnitRequest $request, Unit $unit) {
        return $this->unitService->updateUnit($request->validated(), $unit);
    }

    public function destroy(Unit $unit) {
        return $this->unitService->deleteUnit($unit);
    }
}
