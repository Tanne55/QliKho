@extends('layouts.master')

@section('title', 'Sửa khách hàng')

@section('content')
<div class="card">
    <div class="card-header">
        <b>Sửa thông tin khách hàng</b>
    </div>
    <div class="card-body">
        <form action="{{ route('customers.update', $customer->Id) }}" method="post">
            @csrf
            @method('PUT')
            <div class="row mb-3">
                <label for="Code" class="col-sm-2 col-form-label">Mã khách hàng</label>
                <div class="col-sm-10">
                    <input type="text" name="Code" id="Code" class="form-control" value="{{ old('Code', $customer->Code) }}" />
                </div>
            </div>
            <div class="row mb-3">
                <label for="Name" class="col-sm-2 col-form-label">Tên khách hàng</label>
                <div class="col-sm-10">
                    <input type="text" name="Name" id="Name" class="form-control" value="{{ old('Name', $customer->Name) }}" />
                </div>
            </div>
            <div class="row mb-3">
                <label for="Phone" class="col-sm-2 col-form-label">Số điện thoại</label>
                <div class="col-sm-10">
                    <input type="text" name="Phone" id="Phone" class="form-control" value="{{ old('Phone', $customer->Phone) }}" />
                </div>
            </div>
            <div class="row mb-3">
                <label for="Email" class="col-sm-2 col-form-label">Email</label>
                <div class="col-sm-10">
                    <input type="text" name="Email" id="Email" class="form-control" value="{{ old('Email', $customer->Email) }}" />
                </div>
            </div>
            <div class="row mb-3">
                <label for="Address" class="col-sm-2 col-form-label">Địa chỉ</label>
                <div class="col-sm-10">
                    <input type="text" name="Address" id="Address" class="form-control" value="{{ old('Address', $customer->Address) }}" />
                </div>
            </div>
            <div class="text-center">
                <a href="{{ route('customers.index') }}" class="btn btn-secondary">Quay lại</a>
                <input type="submit" class="btn btn-primary" value="Sửa">
            </div>
        </form>
    </div>
</div>
@endsection
