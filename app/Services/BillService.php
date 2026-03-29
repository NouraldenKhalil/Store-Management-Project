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
            'bill_items.product',
            'bill_items.product.category',
            'bill_items.product.unit'
        ]);

        $data = [
            'bill' => BillResource::make($bill),
        ];
        return $this->sendResponse($data, 'تم الحصول على تفاصيل الفاتورة');
    }

    public function storeBill(array $inputs) {
        $this->billRepository->create($inputs);
        return $this->sendResponse([], 'تم إضافة الفاتورة بنجاح', 201);
    }

   public function delete($money_recovery, Bill $bill)
    {
        return DB::transaction(function () use ($bill, $money_recovery) {
            $bill_value = $bill->total_value;
            $contact_id = $bill->contact_id;
            if ($money_recovery == 1 && $bill->type == BillType::SUPPLIER->value) {
                $contactRepository = app(ContactRepository::class);
                $contact = $contactRepository->find($contact_id);
                $contactRepository->update_debts_value(-($bill_value), $contact);

                $items = $bill->bill_items;
                $productRepository = app(ProductRepository::class);
                foreach ($items as $item) {
                    $product = $productRepository->find($item->product_id);
                    if ($product->quantity < $item->quantity) {
                        throw new NotAvailableDeleteException("الكمية الموجودة لديك من المنتج $product->name غير كافية من أجل استرجاعها للمورد");
                    }
                    $productRepository->update_quantity(-($item->quantity), $product);
                }
            } else if ($money_recovery == 1 && $bill->type == BillType::PRIVATE_CUSTOMER->value) {
                $contactRepository = app(ContactRepository::class);
                $contact = $contactRepository->find($contact_id);
                $contactRepository->update_debts_value($bill_value, $contact);

                $items = $bill->bill_items;
                $productRepository = app(ProductRepository::class);
                foreach ($items as $item) {
                    $product = $productRepository->find($item->product_id);
                    $productRepository->update_quantity($item->quantity, $product);
                }
            } else if ($money_recovery == 1 && $bill->type == BillType::PUBLIC_CUSTOMER->value) {
                $items = $bill->bill_items;
                $productRepository = app(ProductRepository::class);
                foreach ($items as $item) {
                    $product = $productRepository->find($item->product_id);
                    $productRepository->update_quantity($item->quantity, $product);
                }
            }
            $bill->delete();
        });
    }


}
