<?php

namespace App\Repositories;

use App\enums\ContactType;
use App\Models\Contact;

class ContactRepository
{
    public function find(int $contact_id): Contact
    {
        return Contact::find($contact_id);
    }

    public function create(array $data)
    {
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

    public function getPaginatedData($type, $numberPerPage = 10)
    {
        $query = Contact::query();
        if ($type != null) {
            $query = $query->where('type', $type);
        }
        return $query->orderBy('name', 'asc')
            ->cursorPaginate($numberPerPage)
            ->withQueryString();
    }

    public function search($type, string $keyword, $numberPerPage = 10)
    {
        $search_fields = [
            'name',
            'store_name',
            'phone_number',
        ];

        $query = Contact::query();
        if ($type != null) {
            $query = $query->where('type', $type);
        }
        return $query->whereAny($search_fields, 'like', $keyword . '%')
            ->orderBy('name', 'asc')
            ->cursorPaginate($numberPerPage)
            ->withQueryString();
    }
}
