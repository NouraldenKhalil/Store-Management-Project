@extends('admin.layout')

@section('title', 'إدارة الحسابات والاشتراكات')

@section('content')

    @if (session('credentials'))
        @php $cred = session('credentials'); @endphp
        <div class="card cred-card" id="credentials-card">
            <h2>🔑 {{ $cred['title'] }} «{{ $cred['name'] }}»</h2>

            <div class="cred-grid">
                <span class="muted">البريد الإلكتروني</span>
                <code class="cred-value" id="cred-email" dir="ltr">{{ $cred['email'] }}</code>

                <span class="muted">كلمة السر</span>
                <code class="cred-value cred-password" id="cred-password" dir="ltr">{{ $cred['password'] }}</code>
            </div>

            <div class="actions" style="margin-top: 12px;">
                <button type="button" class="btn btn-sm" data-copy="password">نسخ كلمة السر</button>
                <button type="button" class="btn btn-sm btn-ghost" data-copy="both">نسخ بيانات الدخول</button>
            </div>

            @if ($cred['mail_sent'])
                <p class="cred-note cred-ok">✓ أُرسلت البيانات أيضاً إلى بريد المالك.</p>
            @else
                <p class="cred-note cred-warn">⚠ تعذّر إرسال الإيميل — أعطِ المالك كلمة السر بنفسك.</p>
            @endif
            <p class="muted" style="margin: 4px 0 0;">
                لن تظهر كلمة السر مرة أخرى بعد تحديث الصفحة — انسخها الآن.
            </p>
        </div>

        <script>
            (function () {
                var card = document.getElementById('credentials-card');

                // navigator.clipboard يعمل على HTTPS فقط، والخادم الحالي HTTP،
                // فالبديل: نص مخفي يُحدَّد ثم execCommand('copy').
                function copyText(text) {
                    if (navigator.clipboard && window.isSecureContext) {
                        return navigator.clipboard.writeText(text);
                    }
                    return new Promise(function (resolve, reject) {
                        var area = document.createElement('textarea');
                        area.value = text;
                        area.setAttribute('readonly', '');
                        area.style.position = 'fixed';
                        area.style.opacity = '0';
                        document.body.appendChild(area);
                        area.select();
                        var ok = false;
                        try { ok = document.execCommand('copy'); } catch (e) {}
                        document.body.removeChild(area);
                        ok ? resolve() : reject();
                    });
                }

                card.querySelectorAll('[data-copy]').forEach(function (button) {
                    var original = button.textContent;
                    button.addEventListener('click', function () {
                        var email = document.getElementById('cred-email').textContent.trim();
                        var password = document.getElementById('cred-password').textContent.trim();
                        var text = button.dataset.copy === 'both'
                            ? 'البريد الإلكتروني: ' + email + '\nكلمة السر: ' + password
                            : password;
                        copyText(text).then(function () {
                            button.textContent = 'تم النسخ ✓';
                        }, function () {
                            button.textContent = 'تعذّر النسخ — حدّدها يدوياً';
                        });
                        setTimeout(function () { button.textContent = original; }, 2000);
                    });
                });
            })();
        </script>
    @endif

    <div class="card">
        <h2>إنشاء حساب جديد</h2>
        <form method="POST" action="{{ route('admin.stores.store') }}">
            @csrf
            <div class="grid grid-3">
                <div>
                    <label for="name">اسم المتجر</label>
                    <input id="name" name="name" value="{{ old('name') }}" required>
                </div>
                <div>
                    <label for="owner_name">اسم المالك</label>
                    <input id="owner_name" name="owner_name" value="{{ old('owner_name') }}" required>
                </div>
                <div>
                    <label for="email">البريد الإلكتروني</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" required>
                </div>
                <div>
                    <label for="phone_number">رقم الهاتف</label>
                    <input id="phone_number" name="phone_number" value="{{ old('phone_number') }}" required>
                </div>
                <div>
                    <label for="days_active">مدة الاشتراك (يوم)</label>
                    <input id="days_active" name="days_active" type="number" min="1" max="3650"
                           value="{{ old('days_active', 30) }}" required>
                </div>
                <div>
                    <label for="allowed_platforms">المنصّات المسموحة</label>
                    <select id="allowed_platforms" name="allowed_platforms" required>
                        @foreach (\App\Models\Store::PLATFORM_LABELS as $value => $label)
                            <option value="{{ $value }}"
                                @selected(old('allowed_platforms', 'both') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div style="height: 14px;"></div>
            <button class="btn" type="submit">إنشاء وإرسال البيانات للإيميل</button>
            <span class="muted">كلمة السر تُولَّد تلقائياً وتُرسَل إلى بريد المالك.</span>
        </form>
    </div>

    <div class="card">
        <h2>
            الحسابات
            <span class="muted" style="font-weight: 400;">
                — {{ $stores->count() }} حساب · {{ $activeCount }} نشط · {{ $expiredCount }} منتهي
            </span>
        </h2>

        <form method="GET" action="{{ route('admin.stores.index') }}" style="display: flex; gap: 8px; margin-bottom: 14px;">
            <input name="q" value="{{ $keyword }}" placeholder="بحث بالاسم أو الإيميل أو المالك أو الهاتف">
            <button class="btn" type="submit">بحث</button>
            @if ($keyword !== '')
                <a class="btn btn-ghost" href="{{ route('admin.stores.index') }}">إلغاء</a>
            @endif
        </form>

        @if ($stores->isEmpty())
            <p class="muted">لا يوجد حسابات مطابقة.</p>
        @else
            <div class="table-scroll">
                <table>
                    <thead>
                    <tr>
                        <th>المتجر</th>
                        <th>المالك</th>
                        <th>التواصل</th>
                        <th>ينتهي في</th>
                        <th>المتبقي</th>
                        <th>الحالة</th>
                        <th>المنصّة</th>
                        <th>الإجراءات</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($stores as $store)
                        @php
                            $expired = $store->expire_date <= now();
                            // الأيام المتبقية بالتقريب لأعلى: نصف يوم متبقٍّ يظل يوماً
                            $daysLeft = $expired ? 0 : (int) ceil(now()->floatDiffInDays($store->expire_date));
                            $soon = !$expired && $daysLeft <= 7;
                        @endphp
                        <tr>
                            <td>
                                <strong>{{ $store->name }}</strong><br>
                                <span class="muted">أُنشئ {{ $store->created_at?->format('Y-m-d') ?? '—' }}</span>
                            </td>
                            <td>{{ $store->owner_name }}</td>
                            <td>
                                {{ $store->email }}<br>
                                <span class="muted">{{ $store->phone_number }}</span>
                            </td>
                            <td>{{ $store->expire_date->format('Y-m-d') }}</td>
                            <td>{{ $expired ? '—' : $daysLeft . ' يوم' }}</td>
                            <td>
                                @if ($expired)
                                    <span class="badge badge-red">منتهي</span>
                                @elseif ($soon)
                                    <span class="badge badge-amber">يقارب الانتهاء</span>
                                @else
                                    <span class="badge badge-green">نشط</span>
                                @endif
                            </td>
                            <td>
                                {{-- التغيير يسري من أول طلب بلا طرد الأجهزة المسموحة (§4). --}}
                                <form class="inline-form" method="POST"
                                      action="{{ route('admin.stores.updatePlatform', $store) }}">
                                    @csrf
                                    <select name="allowed_platforms" required>
                                        @foreach (\App\Models\Store::PLATFORM_LABELS as $value => $label)
                                            <option value="{{ $value }}"
                                                @selected($store->allowed_platforms === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <button class="btn btn-sm btn-ghost" type="submit">حفظ</button>
                                </form>
                            </td>
                            <td>
                                <div class="actions">
                                    @foreach ([30 => 'شهر', 90 => '3 أشهر', 365 => 'سنة'] as $days => $label)
                                        <form class="inline-form" method="POST"
                                              action="{{ route('admin.stores.extend', $store) }}">
                                            @csrf
                                            <input type="hidden" name="days_active" value="{{ $days }}">
                                            <button class="btn btn-sm btn-ghost" type="submit">+{{ $label }}</button>
                                        </form>
                                    @endforeach

                                    <form class="inline-form" method="POST"
                                          action="{{ route('admin.stores.resetPassword', $store) }}"
                                          onsubmit="return confirm('سيتم توليد كلمة سر جديدة وإرسالها إلى {{ $store->email }}. متابعة؟');">
                                        @csrf
                                        <button class="btn btn-sm btn-ghost" type="submit">كلمة سر جديدة</button>
                                    </form>

                                    @unless ($expired)
                                        <form class="inline-form" method="POST"
                                              action="{{ route('admin.stores.suspend', $store) }}"
                                              onsubmit="return confirm('سيتم إيقاف {{ $store->name }} فوراً وطرده من جميع الأجهزة. متابعة؟');">
                                            @csrf
                                            <button class="btn btn-sm btn-danger" type="submit">إيقاف</button>
                                        </form>
                                    @endunless
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

@endsection
