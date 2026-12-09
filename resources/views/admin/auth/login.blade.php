@extends('layouts.auth')

@section('title', 'دخول الإدارة')

@section('content')
<div class="auth-page">
    <div class="auth-card">
        <h1>زهاب</h1>
        <p>لوحة التحكم الإدارية</p>

        @if ($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('admin.login.submit') }}">
            @csrf
            <div class="form-field">
                <label for="email">البريد الإلكتروني</label>
                <input class="form-control" id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
            </div>
            <div class="form-field">
                <label for="password">كلمة المرور</label>
                <input class="form-control" id="password" type="password" name="password" required autocomplete="current-password">
            </div>
            <button class="btn btn-primary" type="submit" style="width:100%">دخول</button>
        </form>
    </div>
</div>
@endsection
