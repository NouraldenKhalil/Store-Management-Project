<?php

namespace App\Repositories;

use App\enums\ContactType;
use App\enums\PaymentDirection;
use App\Models\Contact;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Tymon\JWTAuth\Facades\JWTAuth;

class PaymentRepository
{
    public function create(array $data){
        return DB::transaction(function () use ($data) {
            $data['store_id'] = JWTAuth::user()->id;
            $payment = Payment::create($data);

            $contact = $payment->contact;
            // أثر الدفعة يُشتق من اتجاهها لا من نوع جهة الاتصال (§0.2)
            if ($payment->direction == PaymentDirection::IN->value) {
                $contactRepository = app(ContactRepository::class);
                $contactRepository->update_debts_value($payment->value, $contact);
            } else if ($payment->direction == PaymentDirection::OUT->value) {
                $contactRepository = app(ContactRepository::class);
                $contactRepository->update_debts_value(-($payment->value), $contact);
            }
            return $payment;
        });
    }

    public function getAllPayments(array $filters) {
        if (!empty($filters['contact_id'])) {
            $query = Payment::with(['contact'])
                ->where('contact_id', $filters['contact_id'])
                ->orderBy('created_at', 'desc');
        } else {
        $query = Payment::with(['contact'])
            ->orderBy('created_at', 'desc');
        }

        $query->where('store_id', JWTAuth::user()->id);

        if (!empty($filters['contact_type'])) {
            $query->whereHas('contact', function ($subQuery) use ($filters) {
                $subQuery->whereIn('type', [$filters['contact_type'], ContactType::BOTH->value]);
            });
        }

        if (!empty($filters['created_at_from'])) {
            $query->whereDate('created_at', '>=', $filters['created_at_from']);
        }

        if (!empty($filters['created_at_to'])) {
            $query->whereDate('created_at', '<=', $filters['created_at_to']);
        }

        return $query->get();
    }

    public function delete($money_recovery, Payment $payment)
    {
        return DB::transaction(function () use ($payment, $money_recovery) {
            $payment_value = $payment->value;
            $contact_id = $payment->contact_id;
            $contactRepository = app(ContactRepository::class);
            // جهة الاتصال تُحمَّل فقط عند الحاجة لعكس الرصيد، ومع المحذوفة ناعماً:
            // ContactRepository::find نوعه Contact غير قابل للـ null فكان يرمي
            // TypeError (500) عند حذف دفعة لجهة اتصال محذوفة.
            $contact = $money_recovery == 1
                ? Contact::withTrashed()->find($contact_id)
                : null;
            // عكس أثر الدفعة اعتماداً على اتجاهها (§0.2)
            if ($contact && $payment->direction == PaymentDirection::IN->value) {
                $contactRepository->update_debts_value(-($payment_value), $contact);
            } else if ($contact && $payment->direction == PaymentDirection::OUT->value) {
                $contactRepository->update_debts_value($payment_value, $contact);
            }
            $payment->delete();
        });
    }
}
