<?php

namespace App\Services;

use App\enums\ContactType;
use App\Http\Resources\BillResource;
use App\Http\Resources\ContactResource;
use App\Http\Resources\PaymentResource;
use App\Models\Contact;
use App\Repositories\ContactRepository;
use App\Traits\ApiResponseTrait;

class ContactService
{
    use ApiResponseTrait;

    private ContactRepository $contactRepository;

    public function __construct(ContactRepository $contactRepository)
    {
        $this->contactRepository = $contactRepository;
    }

    public function getContacts(array $inputs)
    {
        $paginatedData = $this->contactRepository->getAllContacts(isset($inputs['type']) ? $inputs['type'] : null);
        $data = [
            'contacts' => ContactResource::collection($paginatedData),
        ];
        return $this->sendResponse(
            $data,
            'تم الحصول على البيانات بنجاح'
        );
    }

    public function searchContacts(array $inputs)
    {
        $paginatedResults = $this->contactRepository->search(isset($inputs['type']) ? $inputs['type'] : null, $inputs['keyword']);
        $data = [
            'contacts' => ContactResource::collection($paginatedResults),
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
            ->get();
        $payments = $contact->payments()
            ->orderBy('created_at', 'desc')
            ->get();

        $data = [
            'contact' => ContactResource::make($contact),
            'bills' => BillResource::collection($bills),
            'payments' => PaymentResource::collection($payments)
        ];
        return $this->sendResponse(
            $data,
            'تم الحصول على بيانات العميل بنجاح'
        );
    }

    public function updateContact(array $inputs, Contact $contact)
    {
        // §4.4: يُسمح فقط برفع (زبون) أو (مورد) إلى (زبون ومورد)
        if (isset($inputs['type']) && $inputs['type'] != $contact->type) {
            $isUpgrade = $inputs['type'] == ContactType::BOTH->value
                && in_array($contact->type, [ContactType::CUSTOMER->value, ContactType::SUPPLIER->value]);
            if (!$isUpgrade) {
                return $this->sendError('لا يمكن تغيير نوع جهة الاتصال بهذا الشكل', 422);
            }
        }

        $this->contactRepository->update($inputs, $contact);
        return $this->sendResponse([], 'تم تحديث بيانات العميل بنجاح', 201);
    }

    public function deleteContact(Contact $contact)
    {
        $this->contactRepository->delete($contact);
        return $this->sendResponse([], 'تم حذف العميل بنجاح');
    }
}
