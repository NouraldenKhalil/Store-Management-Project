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

    public function getPaginatedData($numberPerPage = 10)
    {
        return Unit::query()
            ->orderBy('name', 'asc')
            ->cursorPaginate($numberPerPage, ['id', 'name'])
            ->withQueryString();
    }

    public function search(string $keyword, $numberPerPage = 10)
    {
        return Unit::query()
            ->where('name', 'like', $keyword . '%')
            ->orderBy('name', 'asc')
            ->cursorPaginate($numberPerPage, ['id', 'name'])
            ->withQueryString();
    }
}
