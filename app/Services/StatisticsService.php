<?php

namespace App\Services;

use App\enums\ContactType;
use App\Models\Contact;
use App\Models\Product;
use App\Repositories\StatisticsRepository;
use App\Traits\ApiResponseTrait;

/**
 * الإحصائيات (/api/stats/*) — قراءة فقط. التعريفات في StatisticsRepository
 * (مطابقة لتقرير الأرباح: المرتجعات تُطرح من المبيعات والتكلفة والربح).
 */
class StatisticsService
{
    use ApiResponseTrait;

    private StatisticsRepository $statisticsRepository;

    public function __construct(StatisticsRepository $statisticsRepository)
    {
        $this->statisticsRepository = $statisticsRepository;
    }

    public function overview(array $inputs)
    {
        $data = $this->statisticsRepository->overview($inputs['from'], $inputs['to'], $inputs['group']);

        return $this->sendResponse($data, 'تم الحصول على الإحصائيات');
    }

    public function topProducts(array $inputs)
    {
        $data = $this->statisticsRepository->topProducts(
            $inputs['from'],
            $inputs['to'],
            $inputs['sort'] ?? 'quantity',
            (int) ($inputs['limit'] ?? 10)
        );

        return $this->sendResponse($data, 'تم الحصول على الإحصائيات');
    }

    public function productsMovement(array $inputs)
    {
        $data = $this->statisticsRepository->productsMovement(
            $inputs['from'],
            $inputs['to'],
            $inputs['group'],
            array_map('intval', $inputs['product_ids'])
        );

        return $this->sendResponse($data, 'تم الحصول على الإحصائيات');
    }

    public function topCustomers(array $inputs)
    {
        $data = $this->statisticsRepository->topCustomers(
            $inputs['from'],
            $inputs['to'],
            $inputs['sort'] ?? 'sales',
            (int) ($inputs['limit'] ?? 10)
        );

        return $this->sendResponse($data, 'تم الحصول على الإحصائيات');
    }

    public function compareCustomers(array $inputs)
    {
        $data = $this->statisticsRepository->compareCustomers(
            $inputs['from'],
            $inputs['to'],
            $inputs['group'],
            array_map('intval', $inputs['contact_ids'])
        );

        return $this->sendResponse($data, 'تم الحصول على الإحصائيات');
    }

    public function productCustomers(Product $product, array $inputs)
    {
        $data = $this->statisticsRepository->productCustomers(
            (int) $product->id,
            $inputs['from'],
            $inputs['to'],
            (int) ($inputs['limit'] ?? 10)
        );

        return $this->sendResponse($data, 'تم الحصول على الإحصائيات');
    }

    public function supplierProducts(Contact $contact, array $inputs)
    {
        if (!in_array($contact->type, [ContactType::SUPPLIER->value, ContactType::BOTH->value], true)) {
            return $this->sendError('الجهة المحددة ليست مورداً', 422);
        }

        $data = $this->statisticsRepository->supplierProducts(
            (int) $contact->id,
            (string) $contact->name,
            $inputs['from'],
            $inputs['to']
        );

        return $this->sendResponse($data, 'تم الحصول على الإحصائيات');
    }
}
