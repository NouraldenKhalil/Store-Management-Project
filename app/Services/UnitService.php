<?php

namespace App\Services;

use App\Http\Resources\UnitResource;
use App\Models\Unit;
use App\Repositories\UnitRepository;
use App\Traits\ApiResponseTrait;

class UnitService
{
    use ApiResponseTrait;
    private UnitRepository $unitRepository;

    public function __construct(UnitRepository $unitRepository){
        $this->unitRepository = $unitRepository;
    }

    public function storeUnit(array $inputs)
    {
        $this->unitRepository->create($inputs);
        return $this->sendResponse([], 'تم إضافة وحدة جديدة بنجاح', 201);
    }

    public function updateUnit(array $inputs, Unit $unit)
    {
        $this->unitRepository->update($inputs, $unit);
        return $this->sendResponse([], 'تم تحديث بيانات الوحدة بنجاح', 201);
    }

    public function deleteUnit(Unit $unit)
    {
        $this->unitRepository->delete($unit);
        return $this->sendResponse([], 'تم حذف الوحدة بنجاح');
    }

    public function getUnits()
    {
        $paginatedData = $this->unitRepository->getPaginatedData();

        $data = [
            'units' => UnitResource::collection($paginatedData),
            'nextPageUrl' => $paginatedData->nextPageUrl(),
            'previousPageUrl' => $paginatedData->previousPageUrl(),
        ];
        return $this->sendResponse(
            $data,
            'تم الحصول على البيانات بنجاح'
        );
    }

    public function searchUnits(array $inputs)
    {
        $paginatedResults = $this->unitRepository->search($inputs['keyword']);

        $data = [
            'units' => UnitResource::collection($paginatedResults),
            'nextPageUrl' => $paginatedResults->nextPageUrl(),
            'previousPageUrl' => $paginatedResults->previousPageUrl(),
        ];
        return $this->sendResponse(
            $data,
            'تم الحصول على نتائج البحث بنجاح'
        );
    }
}
