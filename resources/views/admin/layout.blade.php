<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'لوحة التحكم')</title>
    <style>
        :root {
            --bg: #f4f6fa;
            --card: #ffffff;
            --ink: #1f2542;
            --muted: #6b7390;
            --line: #e2e6f0;
            --primary: #2a3160;
            --green: #1f9d63;
            --amber: #b9821a;
            --red: #cf3b3b;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: var(--bg);
            color: var(--ink);
            font-family: "Segoe UI", Tahoma, "Noto Naskh Arabic", sans-serif;
            font-size: 15px;
            line-height: 1.6;
        }
        a { color: inherit; }
        .topbar {
            background: var(--primary);
            color: #fff;
            padding: 14px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
        }
        .topbar h1 { margin: 0; font-size: 18px; font-weight: 700; }
        .wrap { max-width: 1200px; margin: 0 auto; padding: 20px; }
        .card {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 12px;
            padding: 18px;
            margin-bottom: 18px;
        }
        .card h2 { margin: 0 0 14px; font-size: 16px; }
        label { display: block; font-size: 13px; color: var(--muted); margin-bottom: 4px; }
        input, select {
            width: 100%;
            padding: 9px 11px;
            border: 1px solid var(--line);
            border-radius: 8px;
            font: inherit;
            background: #fff;
            color: var(--ink);
        }
        input:focus, select:focus { outline: 2px solid #c3cbe8; border-color: #c3cbe8; }
        .btn {
            display: inline-block;
            padding: 9px 16px;
            border: 0;
            border-radius: 8px;
            background: var(--primary);
            color: #fff;
            font: inherit;
            cursor: pointer;
            text-decoration: none;
        }
        .btn:hover { opacity: .92; }
        .btn-sm { padding: 6px 10px; font-size: 13px; }
        .btn-ghost { background: #eef1f8; color: var(--ink); }
        .btn-danger { background: var(--red); }
        .grid { display: grid; gap: 12px; }
        .grid-5 { grid-template-columns: repeat(5, 1fr); }
        .grid-4 { grid-template-columns: repeat(4, 1fr); }
        .grid-3 { grid-template-columns: repeat(3, 1fr); }
        @media (max-width: 900px) { .grid-5, .grid-4, .grid-3 { grid-template-columns: 1fr 1fr; } }
        @media (max-width: 560px) { .grid-5, .grid-4, .grid-3 { grid-template-columns: 1fr; } }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th, td { padding: 10px 8px; border-bottom: 1px solid var(--line); text-align: right; }
        th { color: var(--muted); font-weight: 600; font-size: 13px; }
        tr:last-child td { border-bottom: 0; }
        .table-scroll { overflow-x: auto; }
        .badge {
            display: inline-block;
            padding: 2px 9px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }
        .badge-green { background: #e3f5ec; color: var(--green); }
        .badge-amber { background: #fdf2dd; color: var(--amber); }
        .badge-red   { background: #fbe6e6; color: var(--red); }
        .alert {
            padding: 11px 14px;
            border-radius: 10px;
            margin-bottom: 16px;
            border: 1px solid transparent;
        }
        .alert-ok  { background: #e3f5ec; border-color: #bde5d1; color: #157047; }
        .alert-err { background: #fbe6e6; border-color: #f0c4c4; color: #932626; }
        .alert ul { margin: 6px 0 0; padding-inline-start: 18px; }
        .muted { color: var(--muted); font-size: 13px; }
        .actions { display: flex; gap: 6px; flex-wrap: wrap; }
        .cred-card { border: 2px solid var(--primary); background: #f7f8fd; }
        .cred-grid {
            display: grid;
            grid-template-columns: auto 1fr;
            gap: 8px 14px;
            align-items: center;
        }
        .cred-value {
            font-family: Consolas, "Courier New", monospace;
            font-size: 16px;
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 8px;
            padding: 6px 10px;
            justify-self: start;
            user-select: all;
            word-break: break-all;
        }
        .cred-password { font-size: 20px; font-weight: 700; letter-spacing: 1px; }
        .cred-note { margin: 12px 0 0; font-size: 14px; font-weight: 600; }
        .cred-ok { color: var(--green); }
        .cred-warn { color: var(--red); }
        .inline-form { display: inline; }
    </style>
</head>
<body>
<div class="topbar">
    <h1>@yield('title', 'لوحة التحكم')</h1>
    @if (session()->get(\App\Http\Middleware\AdminAuthMiddleware::SESSION_KEY) === true)
        <form method="POST" action="{{ route('admin.logout') }}">
            @csrf
            <button class="btn btn-sm btn-ghost" type="submit">تسجيل الخروج</button>
        </form>
    @endif
</div>

<div class="wrap">
    @if (session('status'))
        <div class="alert alert-ok">{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-err">
            <strong>تعذّر تنفيذ العملية:</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @yield('content')
</div>
</body>
</html>
