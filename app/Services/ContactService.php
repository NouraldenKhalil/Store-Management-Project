<?php

namespace App\Services;

use App\enums\ContactType;
use App\Http\Resources\BillResource;
use App\Http\Resources\BillReturnResource;
use App\Http\Resources\ContactResource;
use App\Http\Resources\OpeningBalanceResource;
use App\Http\Resources\PaymentResource;
use App\Models\Contact;
use App\Repositories\ContactRepository;
use App\Repositories\ContactStatementRepository;
use App\Traits\ApiResponseTrait;
use App\Traits\DateTimeTrait;
use Illuminate\Support\Carbon;

class ContactService
{
    use ApiResponseTrait;
    use DateTimeTrait;

    private ContactRepository $contactRepository;

    public function __construct(ContactRepository $contactRepository)
    {
        $this->contactRepository = $contactRepository;
    }

    /**
     * كشف حساب جهة اتصال (§8.1 من مواصفات 1.9).
     *
     * نهاية المدى بلا وقت تُعتبر نهاية اليوم، وإلا استُبعدت حركات اليوم
     * المختار نفسه من منتقي التواريخ — نفس معالجة الصندوق.
     */
    public function statement(Contact $contact, array $inputs)
    {
        $from = isset($inputs['created_at_from'])
            ? Carbon::parse($inputs['created_at_from'])
                ->startOfDay()->format('Y-m-d H:i:s')
            : null;

        $to = isset($inputs['created_at_to'])
            ? Carbon::parse($inputs['created_at_to'])
                ->endOfDay()->format('Y-m-d H:i:s')
            : null;

        $data = app(ContactStatementRepository::class)->build(
            $contact,
            $from,
            $to,
            $inputs['type'] ?? 'all'
        );

        $data['contact'] = new ContactResource($contact);

        return $this->sendResponse($data, 'تم الحصول على كشف الحساب');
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
            ->withExists('payment')
            ->orderBy('created_at', 'desc')
            ->get();
        $payments = $contact->payments()
            ->orderBy('created_at', 'desc')
            ->get();
        // §2.9: قيود الرصيد السابق والمرتجعات (القديمة والمستقلة) لهذه الجهة
        $openingBalances = $contact->openingBalances()
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->get();
        $returns = $contact->billReturns()
            ->with([
                'contact',
                // المنتج المحذوف ناعماً يبقى ظاهراً في سطور المرتجع
                'items.product' => fn ($query) => $query->withTrashed(),
                'items.product.unit' => fn ($query) => $query->withTrashed(),
            ])
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        $data = [
            'contact' => ContactResource::make($contact),
            'bills' => BillResource::collection($bills),
            'payments' => PaymentResource::collection($payments),
            'opening_balances' => OpeningBalanceResource::collection($openingBalances),
            'returns' => BillReturnResource::collection($returns),
        ];
        return $this->sendResponse(
            $data,
            'تم الحصول على بيانات العميل بنجاح'
        );
    }

    /**
     * §2.10: بحث منتج في سطور فواتير جهة الاتصال ومرتجعاتها، مرتبة created_at تنازلياً.
     */
    public function searchProducts(array $inputs, Contact $contact)
    {
        $rows = $this->contactRepository->searchProductLines($contact->id, $inputs['keyword']);

        $results = $rows->map(function ($row) {
            $quantity = (int) $row->quantity;
            $price = (float) $row->price;
            $discount = (float) ($row->discount ?? 0);
            return [
                'source' => $row->source,
                'document_id' => (int) $row->document_id,
                'bill_type' => $row->source === 'bill' ? $row->bill_type : null,
                'created_at' => $row->created_at ? $this->getDateTime($row->created_at) : null,
                'product_id' => (int) $row->product_id,
                'product_name' => $row->product_name,
                'unit_name' => $row->unit_name,
                'quantity' => $quantity,
                'price' => $price,
                'discount' => $discount,
                'total' => $quantity * $price - $discount,
            ];
        })->values()->all();

        return $this->sendResponse(
            ['results' => $results],
            'تم الحصول على نتائج البحث بنجاح'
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
