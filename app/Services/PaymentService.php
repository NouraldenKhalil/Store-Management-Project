<?php

namespace App\Services;

use App\Http\Resources\PaymentResource;
use App\Models\Payment;
use App\Repositories\PaymentRepository;
use App\Traits\ApiResponseTrait;

class PaymentService
{
    use ApiResponseTrait;

    private PaymentRepository $paymentRepository;

    public function __construct(PaymentRepository $paymentRepository)
    {
        $this->paymentRepository = $paymentRepository;
    }

    public function getPayments(array $inputs)
    {
        $payments = $this->paymentRepository->getAllPayments($inputs);
        $data = [
            'payments' => PaymentResource::collection($payments),
        ];
        return $this->sendResponse(
            $data,
            'تم الحصول على البيانات بنجاح'
        );
    }

    public function create(array $inputs) {
        $this->paymentRepository->create($inputs);
        return $this->sendResponse([], 'تم إضافة الدفعة بنجاح', 201);
    }

    public function deletePayment(array $inputs, Payment $payment)
    {
        $this->paymentRepository->delete($inputs['money_recovery'], $payment);
        return $this->sendResponse([], 'تم حذف الدفعة بنجاح');
    }
}
