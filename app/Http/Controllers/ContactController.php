<?php

namespace App\Http\Controllers;

use App\Http\Requests\Contact\getContactsRequest;
use App\Http\Requests\Contact\SearchContactProductsRequest;
use App\Http\Requests\Contact\SearchContactRequest;
use App\Http\Requests\Contact\StoreContactRequest;
use App\Http\Requests\Contact\UpdateContactRequest;
use App\Http\Requests\Contact\StatementRequest;
use App\Models\Contact;
use App\Services\ContactService;

class ContactController extends Controller
{
    private ContactService  $contactService;

    public function __construct(ContactService $contactService) {
        $this->contactService = $contactService;
}
    public function index(getContactsRequest $request) {
        return $this->contactService->getContacts($request->validated());
    }

    public function search(SearchContactRequest $request){
        return $this->contactService->searchContacts($request->validated());
    }

    public function store(StoreContactRequest $request) {
        return $this->contactService->storeContact($request->validated());
    }

    public function show(Contact $contact) {
        return $this->contactService->getContact($contact);
    }

    public function productSearch(SearchContactProductsRequest $request, Contact $contact) {
        return $this->contactService->searchProducts($request->validated(), $contact);
    }

    public function update(UpdateContactRequest $request, Contact $contact) {
        return $this->contactService->updateContact($request->validated(), $contact);
    }

    public function destroy(Contact $contact) {
        return $this->contactService->deleteContact($contact);
    }

    public function statement(StatementRequest $request, Contact $contact)
    {
        return $this->contactService->statement($contact, $request->validated());
    }
}
