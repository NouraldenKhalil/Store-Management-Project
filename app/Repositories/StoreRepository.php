<?php

namespace App\Repositories;

use App\Models\Store;
use Illuminate\Support\Facades\Hash;

class StoreRepository
{
    public function create(array $data)
    {
        return Store::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'phone_number' => $data['phone_number'],
            'owner_name' => $data['owner_name'],
            'expire_date' => now()->addDays($data['days_active'])
        ]);
    }

    public function update(array $data, Store $store)
    {
        return $store->update($data);
    }
}
