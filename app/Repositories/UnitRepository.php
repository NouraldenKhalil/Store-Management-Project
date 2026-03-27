<?php

namespace App\Repositories;

use App\Models\Unit;
use Tymon\JWTAuth\Facades\JWTAuth;

class UnitRepository
{
    public function create(array $data)
    {
        $data['store_id'] = JWTAuth::user()->id;
        return Unit::create($data);
    }

    public function update(array $data, Unit $unit) {
        return $unit->update($data);
    }

    public function delete(Unit $unit) {
        return $unit->delete();
    }

    public function getAllUnits()
    {
        return Unit::query()
            ->where('store_id', JWTAuth::user()->id)
            ->orderBy('name', 'asc')
            ->get();
    }

    public function search(string $keyword)
    {
        return Unit::query()
            ->where('store_id', JWTAuth::user()->id)
            ->where('name', 'like', $keyword . '%')
            ->orderBy('name', 'asc')
            ->get();
    }
}
