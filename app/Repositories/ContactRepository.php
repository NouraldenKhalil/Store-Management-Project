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

    public function getPaginatedFilteredData(string $type, $numberPerPage = 10)
    {
        return Contact::query()
            ->where('type', $type)
            ->orderBy('name', 'asc')
            ->cursorPaginate($numberPerPage, ['id', 'name', 'store_name', 'phone_number', 'debts_value'])
            ->withQueryString();
    }

    public function getPaginatedData($numberPerPage = 10)
    {
        return Contact::query()
            ->orderBy('name', 'asc')
            ->cursorPaginate($numberPerPage, ['id', 'name', 'store_name', 'phone_number', 'type', 'debts_value'])
            ->withQueryString();
    }

    public function searchWithFilter(string $type, string $keyword, $numberPerPage = 10)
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
            ->cursorPaginate($numberPerPage, ['id', 'name', 'store_name', 'phone_number', 'debts_value'])
            ->withQueryString();
    }

    public function search(string $keyword, $numberPerPage = 10)
    {
        $search_fields = [
            'name',
            'store_name',
            'phone_number',
        ];

        return Contact::query()
            ->whereAny($search_fields, 'like', $keyword . '%')
            ->orderBy('name', 'asc')
            ->cursorPaginate($numberPerPage, ['id', 'name', 'store_name', 'phone_number', 'type', 'debts_value'])
            ->withQueryString();
    }
}
