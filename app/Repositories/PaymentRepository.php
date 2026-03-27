<?php

namespace App\Repositories;

use App\enums\ContactType;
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
            if($contact->type == ContactType::CUSTOMER->value) {
                $contactRepository = app(ContactRepository::class);
                $contactRepository->update_debts_value( $payment->value, $contact);
            } else if ($contact->type == ContactType::SUPPLIER->value) {
                $contactRepository = app(ContactRepository::class);
                $contactRepository->update_debts_value( -($payment->value), $contact);
            }
            return $payment;
        });
    }

    public function getAllPayments(array $filters) {
        if (!empty($filters['contact_id'])) {
            $contact = app(ContactRepository::class)->find($filters['contact_id']);
            $query = $contact->payments()
                ->with(['contact'])
                ->orderBy('created_at', 'desc');;
        } else {
        $query = Payment::with(['contact'])
            ->orderBy('created_at', 'desc');
        }

        $query->where('store_id', JWTAuth::user()->id);

        if (!empty($filters['contact_type'])) {
            $query->whereHas('contact', function ($subQuery) use ($filters) {
                $subQuery->where('type', $filters['contact_type']);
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
            $contact = $contactRepository->find($contact_id);
            if ($money_recovery == 1 && $contact->type == ContactType::CUSTOMER->value) {
                $contactRepository->update_debts_value(-($payment_value), $contact);
            } else if ($money_recovery == 1 && $contact->type == ContactType::SUPPLIER->value) {
                $contactRepository->update_debts_value($payment_value, $contact);
            }
            $payment->delete();
        });
    }
}
