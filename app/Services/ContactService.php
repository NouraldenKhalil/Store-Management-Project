<?php

namespace App\Services;

use App\Http\Resources\BillResource;
use App\Http\Resources\ContactResource;
use App\Models\Contact;
use App\Repositories\ContactRepository;
use App\Traits\ApiResponseTrait;

class ContactService
{
    use ApiResponseTrait;
    private ContactRepository $contactRepository;

    public function __construct(ContactRepository $contactRepository){
        $this->contactRepository = $contactRepository;
    }

    public function getContacts(array $inputs)
    {
        if (isset($inputs['type'])) {
            $paginatedData = $this->contactRepository->getPaginatedFilteredData($inputs['type']);
        } else {
            $paginatedData = $this->contactRepository->getPaginatedData();
        }
        $data = [
            'contacts' => ContactResource::collection($paginatedData),
            'nextPageUrl' => $paginatedData->nextPageUrl(),
            'previousPageUrl' => $paginatedData->previousPageUrl(),
        ];
        return $this->sendResponse(
            $data,
            'تم الحصول على البيانات بنجاح'
        );
    }

    public function searchContacts(array $inputs)
    {
        if (isset($inputs['type'])) {
            $paginatedResults = $this->contactRepository->searchWithFilter($inputs['type'], $inputs['keyword']);
        } else {
            $paginatedResults = $this->contactRepository->search($inputs['keyword']);
        }
        $data = [
            'contacts' => ContactResource::collection($paginatedResults),
            'nextPageUrl' => $paginatedResults->nextPageUrl(),
            'previousPageUrl' => $paginatedResults->previousPageUrl(),
        ];
        return $this->sendResponse(
            $data,
            'تم الحصول على نتائج البحث بنجاح'
        );
    }

    public function storeContact(array $inputs)
    {
        $this->contactRepository->create($inputs);
        return $this->sendResponse([], 'تم إضافة العميل بنجاح', 201);
    }

    public function getContact(Contact $contact)
    {
        $bills = $contact->bills()
            ->orderBy('created_at', 'desc')
            ->cursorPaginate(10, ['id', 'contact_id', 'total_value', 'paid_value', 'status', 'created_at'])
            ->withQueryString();

        $data = [
            'contact' => ContactResource::make($contact),
            'bills' => BillResource::collection($bills),
            'nextPageUrl' => $bills->nextPageUrl(),
            'previousPageUrl' => $bills->previousPageUrl(),
        ];
        return $this->sendResponse(
            $data,
            'تم الحصول على بيانات العميل بنجاح'
        );
    }

    public function updateContact(array $inputs, Contact $contact)
    {
        $this->contactRepository->update($inputs, $contact);
        return $this->sendResponse([], 'تم تحديث بيانات العميل بنجاح', 201);
    }

    public function deleteContact(Contact $contact)
    {
        $this->contactRepository->delete($contact);
        return $this->sendResponse([], 'تم حذف العميل بنجاح');
    }
}
