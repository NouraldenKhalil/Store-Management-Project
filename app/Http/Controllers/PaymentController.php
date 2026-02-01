<?php

namespace App\Http\Controllers;

use App\Http\Requests\Payment\DeletePaymentRequest;
use App\Http\Requests\Payment\GetPaymentsRequest;
use App\Http\Requests\Payment\StorePaymentRequest;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    private PaymentService $paymentService;

    public function __construct(PaymentService $paymentService) {
        $this->paymentService = $paymentService;
    }

    public function index(GetPaymentsRequest $request) {
        return $this->paymentService->getPayments($request->validated());
    }

    public function store(StorePaymentRequest $request){
        return $this->paymentService->create($request->validated());
    }

    public function destroy(DeletePaymentRequest $request, Payment $payment)
    {
        return $this->paymentService->deletePayment($request->validated(), $payment);
    }

}
