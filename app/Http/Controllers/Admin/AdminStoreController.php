<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CreateStoreRequest;
use App\Http\Requests\Admin\ExtendSubscriptionRequest;
use App\Models\Store;
use App\Services\AdminStoreService;
use Illuminate\Http\Request;

class AdminStoreController extends Controller
{
    private AdminStoreService $adminStoreService;

    public function __construct(AdminStoreService $adminStoreService)
    {
        $this->adminStoreService = $adminStoreService;
    }

    public function index(Request $request)
    {
        $keyword = trim((string) $request->query('q', ''));

        $query = Store::query()->orderBy('expire_date', 'asc');

        if ($keyword !== '') {
            $query->where(function ($sub) use ($keyword) {
                foreach (['name', 'email', 'owner_name', 'phone_number'] as $field) {
                    $sub->orWhere($field, 'like', '%' . $keyword . '%');
                }
            });
        }

        $stores = $query->get();

        return view('admin.stores.index', [
            'stores' => $stores,
            'keyword' => $keyword,
            'activeCount' => $stores->where('expire_date', '>', now())->count(),
            'expiredCount' => $stores->where('expire_date', '<=', now())->count(),
        ]);
    }

    public function store(CreateStoreRequest $request)
    {
        $result = $this->adminStoreService->createStore($request->validated());

        return redirect()
            ->route('admin.stores.index')
            ->with('status', 'تم إنشاء حساب "' . $result['store']->name . '" وأُرسلت بياناته إلى ' . $result['store']->email);
    }

    public function extend(ExtendSubscriptionRequest $request, Store $store)
    {
        $expire = $this->adminStoreService->extendSubscription(
            $store,
            (int) $request->validated()['days_active']
        );

        return redirect()
            ->route('admin.stores.index')
            ->with('status', 'تم تمديد اشتراك "' . $store->name . '" حتى ' . $expire->format('Y-m-d'));
    }

    public function resetPassword(Store $store)
    {
        $this->adminStoreService->resetPassword($store);

        return redirect()
            ->route('admin.stores.index')
            ->with('status', 'تم تعيين كلمة سر جديدة لـ "' . $store->name . '" وإرسالها إلى ' . $store->email);
    }

    public function suspend(Store $store)
    {
        $this->adminStoreService->suspend($store);

        return redirect()
            ->route('admin.stores.index')
            ->with('status', 'تم إيقاف "' . $store->name . '" وطرده من جميع الأجهزة');
    }
}
