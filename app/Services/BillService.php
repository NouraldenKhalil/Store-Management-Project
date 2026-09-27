<?php

namespace App\Services;

use App\Http\Resources\BillResource;
use App\Models\Bill;
use App\Repositories\BillRepository;
use App\Traits\ApiResponseTrait;

class BillService
{
    use ApiResponseTrait;

    private BillRepository $billRepository;

    public function __construct(BillRepository $billRepository)
    {
        $this->billRepository = $billRepository;
    }

    public function getBills(array $inputs)
    {
        $paginatedData = $this->billRepository->getAllBills($inputs);
        $data = [
            'bills' => BillResource::collection($paginatedData),
        ];
        return $this->sendResponse(
            $data,
            'تم الحصول على البيانات بنجاح'
        );
    }

    public function getBill(Bill $bill) {
        $bill->load([
            'contact',
            'bill_items',
            // المنتج المحذوف ناعماً يبقى ظاهراً في تفاصيل الفواتير القديمة
            'bill_items.product' => function ($query) {
                $query->withTrashed();
            },
            'bill_items.product.category',
            'bill_items.product.unit',
        ]);
        // paid (§2.3) = وجود دفعة مرتبطة بـ bill_id
        $bill->loadExists('payment');

        $data = [
            'bill' => BillResource::make($bill),
        ];
        return $this->sendResponse($data, 'تم الحصول على تفاصيل الفاتورة');
    }

    public function storeBill(array $inputs) {
        $bill = $this->billRepository->create($inputs);

        // رقم الفاتورة يُعاد ليطبعه الكاشير على الإيصال (§3.4 من مواصفات 1.4)
        return $this->sendResponse(['bill_id' => $bill->id], 'تم إضافة الفاتورة بنجاح', 201);
    }

    public function updateBill(array $inputs, Bill $bill)
    {
        $this->billRepository->update($inputs, $bill);
        return $this->sendResponse([], 'تم تعديل الفاتورة بنجاح');
    }

    public function updateNote(array $inputs, Bill $bill)
    {
        $this->billRepository->updateNote($inputs['note'] ?? null, $bill);
        return $this->sendResponse([], 'تم تحديث ملاحظة الفاتورة');
    }

    public function deleteBill(array $inputs, Bill $bill)
    {
        $this->billRepository->delete($inputs['money_recovery'], $bill);
        return $this->sendResponse([], 'تم حذف الفاتورة بنجاح');
    }
}
