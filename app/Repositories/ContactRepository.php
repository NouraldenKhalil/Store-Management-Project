<?php

namespace App\Repositories;

use App\enums\ContactType;
use App\Models\Contact;

class ContactRepository {

    public function create(array $data)
    {
       return Contact::create($data);
    }

    public function update(array $data, Contact $contact) {
        return $contact->update($data);
    }

    public function delete(Contact $contact) {
        return $contact->delete();
    }

    public function getPaginatedData(string $type, $numberPerPage = 10)
    {
        return Contact::query()
            ->where('type', $type)
            ->orderBy('name', 'asc')
            ->cursorPaginate($numberPerPage, ['id', 'name', 'store_name', 'phone_number'])
            ->withQueryString();
    }

    public function search(string $type, string $keyword, $numberPerPage = 10)
    {
        $search_fields = [
            'name',
            'store_name',
            'phone_number',
        ];

        return Contact::query()
            ->where('type', $type)
            ->whereAny($search_fields, 'like', $keyword . '%')
            ->orderBy('name', 'asc')
            ->cursorPaginate($numberPerPage, ['id', 'name', 'store_name', 'phone_number'])
            ->withQueryString();
    }
}
