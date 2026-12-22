@extends('layouts.master')

@section('title', 'Thêm người dùng')

@section('content')
<div class="card">
    <div class="card-header">
        <b>Thêm người dùng mới</b>
    </div>
    <div class="card-body">
        <form action="{{ route('users.store') }}" method="post">
            @csrf
            <div class="row mb-3">
                <label for="name" class="col-sm-2 col-form-label">Họ tên</label>
                <div class="col-sm-10">
                    <input type="text" name="name" id="name" class="form-control" value="{{ old('name') }}" />
                </div>
            </div>
            <div class="row mb-3">
                <label for="email" class="col-sm-2 col-form-label">Email</label>
                <div class="col-sm-10">
                    <input type="text" name="email" id="email" class="form-control" value="{{ old('email') }}" />
                </div>
            </div>
            <div class="row mb-3">
                <label for="Phone" class="col-sm-2 col-form-label">Số điện thoại</label>
                <div class="col-sm-10">
                    <input type="text" name="Phone" id="Phone" class="form-control" value="{{ old('Phone') }}" />
                </div>
            </div>
            <div class="row mb-3">
                <label for="password" class="col-sm-2 col-form-label">Mật khẩu</label>
                <div class="col-sm-10">
                    <input type="password" name="password" id="password" class="form-control" />
                </div>
            </div>
            <div class="row mb-3">
                <label for="FK_Role" class="col-sm-2 col-form-label">Quyền</label>
                <div class="col-sm-10">
                    <select name="FK_Role" id="FK_Role" class="form-select">
                        @foreach ($roles as $role)
                        <option value="{{ $role->Id }}" @selected(old('FK_Role') == $role->Id)>{{ $role->Name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="row mb-3">
                <div class="col-sm-10 offset-sm-2">
                    <div class="form-check">
                        <input type="checkbox" name="IsActive" id="IsActive" value="1" class="form-check-input" @checked(old('IsActive', true))>
                        <label for="IsActive" class="form-check-label">Đang hoạt động</label>
                    </div>
                </div>
            </div>
            <div class="text-center">
                <a href="{{ route('users.index') }}" class="btn btn-secondary">Quay lại</a>
                <input type="submit" class="btn btn-primary" value="Thêm">
            </div>
        </form>
    </div>
</div>
@endsection
