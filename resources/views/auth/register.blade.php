@extends('layouts.auth')

@section('title', 'Đăng ký')

@section('content')
<div class="card">
    <div class="card-header"><b>Đăng ký tài khoản nhân viên kho</b></div>
    <div class="card-body">
        <form action="{{ route('register') }}" method="post">
            @csrf
            <div class="mb-3">
                <label for="name" class="form-label">Họ tên</label>
                <input type="text" name="name" id="name" class="form-control" value="{{ old('name') }}" required />
            </div>
            <div class="mb-3">
                <label for="email" class="form-label">Email</label>
                <input type="email" name="email" id="email" class="form-control" value="{{ old('email') }}" required />
            </div>
            <div class="mb-3">
                <label for="Phone" class="form-label">Số điện thoại</label>
                <input type="text" name="Phone" id="Phone" class="form-control" value="{{ old('Phone') }}" />
            </div>
            <div class="mb-3">
                <label for="password" class="form-label">Mật khẩu</label>
                <input type="password" name="password" id="password" class="form-control" required />
            </div>
            <div class="mb-3">
                <label for="password_confirmation" class="form-label">Nhập lại mật khẩu</label>
                <input type="password" name="password_confirmation" id="password_confirmation" class="form-control" required />
            </div>
            <input type="submit" class="btn btn-primary w-100" value="Đăng ký">
        </form>
    </div>
    <div class="card-footer text-center">
        Đã có tài khoản? <a href="{{ route('login') }}">Đăng nhập</a>
    </div>
</div>
@endsection
