<?php

namespace App\Http\Controllers;

use App\Http\Requests\Statistics\CustomersCompareStatsRequest;
use App\Http\Requests\Statistics\OverviewStatsRequest;
use App\Http\Requests\Statistics\ProductCustomersStatsRequest;
use App\Http\Requests\Statistics\ProductsMovementStatsRequest;
use App\Http\Requests\Statistics\SupplierProductsStatsRequest;
use App\Http\Requests\Statistics\TopCustomersStatsRequest;
use App\Http\Requests\Statistics\TopProductsStatsRequest;
use App\Models\Contact;
use App\Models\Product;
use App\Services\StatisticsService;

class StatisticsController extends Controller
{
    public StatisticsService $statisticsService;

    public function __construct(StatisticsService $statisticsService)
    {
        $this->statisticsService = $statisticsService;
    }

    public function overview(OverviewStatsRequest $request)
    {
        return $this->statisticsService->overview($request->validated());
    }

    public function topProducts(TopProductsStatsRequest $request)
    {
        return $this->statisticsService->topProducts($request->validated());
    }

    public function productsMovement(ProductsMovementStatsRequest $request)
    {
        return $this->statisticsService->productsMovement($request->validated());
    }

    public function productCustomers(ProductCustomersStatsRequest $request, Product $product)
    {
        return $this->statisticsService->productCustomers($product, $request->validated());
    }

    public function topCustomers(TopCustomersStatsRequest $request)
    {
        return $this->statisticsService->topCustomers($request->validated());
    }

    public function compareCustomers(CustomersCompareStatsRequest $request)
    {
        return $this->statisticsService->compareCustomers($request->validated());
    }

    public function supplierProducts(SupplierProductsStatsRequest $request, Contact $contact)
    {
        return $this->statisticsService->supplierProducts($contact, $request->validated());
    }
}
