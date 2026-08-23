<?php

namespace App\Repositories;

use App\enums\ContactType;
use App\Models\Contact;
use Tymon\JWTAuth\Facades\JWTAuth;

class ContactRepository
{
    public function find(int $contact_id): Contact
    {
        return Contact::find($contact_id);
    }

    public function create(array $data)
    {
        $data['store_id'] = JWTAuth::user()->id;
        $data['opening_balance'] = $data['opening_balance'] ?? 0;
        $data['debts_value'] = $data['opening_balance'];
        return Contact::create($data);
    }

    public function update(array $data, Contact $contact)
    {
        return $contact->update($data);
    }

    public function update_debts_value(float $value, Contact $contact) {
        $new_debts = $contact->debts_value + $value;
        return $contact->update(['debts_value' => $new_debts]);
    }

    public function delete(Contact $contact)
    {
        return $contact->delete();
    }

    public function getAllContacts($type)
    {
        $query = Contact::query()
            ->where('store_id', JWTAuth::user()->id);
        if ($type != null) {
            $query = $query->whereIn('type', [$type, ContactType::BOTH->value]);
        }
        return $query->orderBy('name', 'asc')->get();
    }

    public function search($type, string $keyword)
    {
        $search_fields = [
            'name',
            'store_name',
            'phone_number',
        ];

        $query = Contact::query()
            ->where('store_id', JWTAuth::user()->id);
        if ($type != null) {
            $query = $query->whereIn('type', [$type, ContactType::BOTH->value]);
        }
        return $query->whereAny($search_fields, 'like', $keyword . '%')
            ->orderBy('name', 'asc')
            ->get();
    }
}
