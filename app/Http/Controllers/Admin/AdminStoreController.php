<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CreateStoreRequest;
use App\Http\Requests\Admin\ExtendSubscriptionRequest;
use App\Http\Requests\Admin\UpdatePlatformRequest;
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

        // الصفحة قد تحمل كلمة سر معروضة لمرة واحدة (بعد إنشاء حساب أو تعيين
        // كلمة سر جديدة) — no-store يمنع المتصفح من حفظها فتعود بزر الرجوع.
        return response()
            ->view('admin.stores.index', [
                'stores' => $stores,
                'keyword' => $keyword,
                'activeCount' => $stores->where('expire_date', '>', now())->count(),
                'expiredCount' => $stores->where('expire_date', '<=', now())->count(),
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private')
            ->header('Pragma', 'no-cache');
    }

    public function store(CreateStoreRequest $request)
    {
        $result = $this->adminStoreService->createStore($request->validated());

        return $this->redirectWithCredentials(
            'تم إنشاء حساب',
            $result['store'],
            $result['password'],
            $result['mail_sent']
        );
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

    public function updatePlatform(UpdatePlatformRequest $request, Store $store)
    {
        $this->adminStoreService->updatePlatform(
            $store,
            $request->validated()['allowed_platforms']
        );

        return redirect()
            ->route('admin.stores.index')
            ->with('status', 'تم تحديث منصّات الدخول لـ "' . $store->name . '"');
    }

    public function resetPassword(Store $store)
    {
        $result = $this->adminStoreService->resetPassword($store);

        return $this->redirectWithCredentials(
            'تم تعيين كلمة سر جديدة لحساب',
            $store,
            $result['password'],
            $result['mail_sent']
        );
    }

    /**
     * يعرض كلمة السر للمدير مرة واحدة: flash تبقى للطلب التالي فقط، فتختفي
     * عند أي تحديث للصفحة بعد ذلك.
     */
    private function redirectWithCredentials(string $title, Store $store, string $password, bool $mailSent)
    {
        return redirect()
            ->route('admin.stores.index')
            ->with('credentials', [
                'title' => $title,
                'name' => $store->name,
                'email' => $store->email,
                'password' => $password,
                'mail_sent' => $mailSent,
            ]);
    }

    public function suspend(Store $store)
    {
        $this->adminStoreService->suspend($store);

        return redirect()
            ->route('admin.stores.index')
            ->with('status', 'تم إيقاف "' . $store->name . '" وطرده من جميع الأجهزة');
    }
}
