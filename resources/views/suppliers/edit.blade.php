@extends('layouts.master')

@section('title', 'Sửa nhà cung cấp')

@section('content')
<div class="card">
    <div class="card-header">
        <b>Sửa thông tin nhà cung cấp</b>
    </div>
    <div class="card-body">
        <form action="{{ route('suppliers.update', $supplier->Id) }}" method="post">
            @csrf
            @method('PUT')
            <div class="row mb-3">
                <label for="Code" class="col-sm-2 col-form-label">Mã nhà cung cấp</label>
                <div class="col-sm-10">
                    <input type="text" name="Code" id="Code" class="form-control" value="{{ old('Code', $supplier->Code) }}" />
                </div>
            </div>
            <div class="row mb-3">
                <label for="Name" class="col-sm-2 col-form-label">Tên nhà cung cấp</label>
                <div class="col-sm-10">
                    <input type="text" name="Name" id="Name" class="form-control" value="{{ old('Name', $supplier->Name) }}" />
                </div>
            </div>
            <div class="row mb-3">
                <label for="Phone" class="col-sm-2 col-form-label">Số điện thoại</label>
                <div class="col-sm-10">
                    <input type="text" name="Phone" id="Phone" class="form-control" value="{{ old('Phone', $supplier->Phone) }}" />
                </div>
            </div>
            <div class="row mb-3">
                <label for="Email" class="col-sm-2 col-form-label">Email</label>
                <div class="col-sm-10">
                    <input type="text" name="Email" id="Email" class="form-control" value="{{ old('Email', $supplier->Email) }}" />
                </div>
            </div>
            <div class="row mb-3">
                <label for="Address" class="col-sm-2 col-form-label">Địa chỉ</label>
                <div class="col-sm-10">
                    <input type="text" name="Address" id="Address" class="form-control" value="{{ old('Address', $supplier->Address) }}" />
                </div>
            </div>
            <div class="text-center">
                <a href="{{ route('suppliers.index') }}" class="btn btn-secondary">Quay lại</a>
                <input type="submit" class="btn btn-primary" value="Sửa">
            </div>
        </form>
    </div>
</div>
@endsection
