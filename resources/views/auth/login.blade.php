@extends('layouts.auth')

@section('title', 'Đăng nhập')

@section('content')
<div class="card">
    <div class="card-header"><b>Đăng nhập</b></div>
    <div class="card-body">
        <form action="{{ route('login') }}" method="post">
            @csrf
            <div class="mb-3">
                <label for="email" class="form-label">Email</label>
                <input type="email" name="email" id="email" class="form-control" value="{{ old('email') }}" required autofocus />
            </div>
            <div class="mb-3">
                <label for="password" class="form-label">Mật khẩu</label>
                <input type="password" name="password" id="password" class="form-control" required />
            </div>
            <div class="form-check mb-3">
                <input type="checkbox" name="remember" id="remember" value="1" class="form-check-input">
                <label for="remember" class="form-check-label">Ghi nhớ đăng nhập</label>
            </div>
            <div class="text-center">
                <input type="submit" class="btn btn-primary w-100" value="Đăng nhập">
            </div>
        </form>
    </div>
    <div class="card-footer text-center">
        Chưa có tài khoản? <a href="{{ route('register') }}">Đăng ký</a>
    </div>
</div>
@endsection
