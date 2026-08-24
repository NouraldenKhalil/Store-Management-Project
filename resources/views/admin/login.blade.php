@extends('admin.layout')

@section('title', 'دخول لوحة التحكم')

@section('content')
    <div class="card" style="max-width: 420px; margin: 40px auto;">
        <h2>دخول المدير</h2>
        <form method="POST" action="{{ route('admin.login.attempt') }}">
            @csrf
            <label for="password">كلمة السر</label>
            <input id="password" name="password" type="password" autocomplete="current-password" autofocus required>
            <div style="height: 14px;"></div>
            <button class="btn" type="submit" style="width: 100%;">دخول</button>
        </form>
        <p class="muted" style="margin-bottom: 0;">هذه الصفحة مخصصة لمدير النظام فقط.</p>
    </div>
@endsection
