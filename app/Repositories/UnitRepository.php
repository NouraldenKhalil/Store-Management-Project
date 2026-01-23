<?php

namespace App\Repositories;

use App\Models\Unit;

class UnitRepository
{
    public function create(array $data)
    {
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
            ->orderBy('name', 'asc')
            ->get();
    }

    public function search(string $keyword)
    {
        return Unit::query()
            ->where('name', 'like', $keyword . '%')
            ->orderBy('name', 'asc')
            ->get();
    }
}
