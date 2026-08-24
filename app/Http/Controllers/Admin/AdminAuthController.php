<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AdminAuthMiddleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AdminAuthController extends Controller
{
    public function showLogin()
    {
        if (request()->session()->get(AdminAuthMiddleware::SESSION_KEY) === true) {
            return redirect()->route('admin.stores.index');
        }

        return view('admin.login');
    }

    public function login(Request $request)
    {
        $request->validate(
            ['password' => 'required|string'],
            ['password.required' => 'أدخل كلمة السر']
        );

        $expected = (string) config('admin.password');

        if ($expected === '') {
            throw ValidationException::withMessages([
                'password' => 'لم تُضبط كلمة سر المدير. أضف ADMIN_PASSWORD إلى ملف .env على الخادم.',
            ]);
        }

        // hash_equals: مقارنة ثابتة الزمن حتى لا تُسرَّب كلمة السر
        // عبر قياس فروق زمن الاستجابة.
        if (!hash_equals($expected, (string) $request->input('password'))) {
            throw ValidationException::withMessages([
                'password' => 'كلمة السر غير صحيحة',
            ]);
        }

        // تجديد معرّف الجلسة بعد الدخول يمنع تثبيت الجلسة (session fixation)
        $request->session()->regenerate();
        $request->session()->put(AdminAuthMiddleware::SESSION_KEY, true);

        return redirect()->route('admin.stores.index');
    }

    public function logout(Request $request)
    {
        $request->session()->forget(AdminAuthMiddleware::SESSION_KEY);
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
