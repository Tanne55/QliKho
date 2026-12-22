@extends('layouts.master')

@section('title', 'Đổi mật khẩu')

@section('content')
<div class="card" style="max-width: 600px">
    <div class="card-header"><b>Đổi mật khẩu</b></div>
    <div class="card-body">
        <form action="{{ route('password.update') }}" method="post">
            @csrf
            @method('PUT')
            <div class="row mb-3">
                <label for="current_password" class="col-sm-4 col-form-label">Mật khẩu hiện tại</label>
                <div class="col-sm-8">
                    <input type="password" name="current_password" id="current_password" class="form-control" required />
                </div>
            </div>
            <div class="row mb-3">
                <label for="password" class="col-sm-4 col-form-label">Mật khẩu mới</label>
                <div class="col-sm-8">
                    <input type="password" name="password" id="password" class="form-control" required />
                </div>
            </div>
            <div class="row mb-3">
                <label for="password_confirmation" class="col-sm-4 col-form-label">Nhập lại mật khẩu mới</label>
                <div class="col-sm-8">
                    <input type="password" name="password_confirmation" id="password_confirmation" class="form-control" required />
                </div>
            </div>
            <div class="text-center">
                <a href="{{ route('dashboard') }}" class="btn btn-secondary">Quay lại</a>
                <input type="submit" class="btn btn-primary" value="Đổi mật khẩu">
            </div>
        </form>
    </div>
</div>
@endsection
