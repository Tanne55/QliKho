@extends('layouts.master')

@section('title', $user->name)

@section('content')
<div class="card">
    <div class="card-header">
        <div class="row">
            <div class="col col-md-6">
                <b>Thông tin người dùng chi tiết</b>
            </div>
            <div class="col col-md-6">
                <a href="{{ route('users.index') }}" class="btn btn-success btn-sm float-end">Xem tất cả người dùng</a>
            </div>
        </div>
    </div>
    <div class="card-body">
        <div class="row mb-2">
            <label class="col-sm-2 col-form-label"><b>Họ tên</b></label>
            <div class="col-sm-10 col-form-label">{{ $user->name }}</div>
        </div>
        <div class="row mb-2">
            <label class="col-sm-2 col-form-label"><b>Email</b></label>
            <div class="col-sm-10 col-form-label">{{ $user->email }}</div>
        </div>
        <div class="row mb-2">
            <label class="col-sm-2 col-form-label"><b>Số điện thoại</b></label>
            <div class="col-sm-10 col-form-label">{{ $user->Phone }}</div>
        </div>
        <div class="row mb-2">
            <label class="col-sm-2 col-form-label"><b>Quyền</b></label>
            <div class="col-sm-10 col-form-label">{{ $user->role?->Name }}</div>
        </div>
        <div class="row mb-3">
            <label class="col-sm-2 col-form-label"><b>Trạng thái</b></label>
            <div class="col-sm-10 col-form-label">{{ $user->IsActive ? 'Hoạt động' : 'Đã khóa' }}</div>
        </div>
        <a href="{{ route('users.index') }}" class="btn btn-secondary">Quay lại</a>
    </div>
</div>
@endsection
