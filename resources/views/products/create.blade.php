@extends('layouts.master')

@section('title', 'Thêm sản phẩm')

@section('content')
<div class="card">
    <div class="card-header">
        <b>Thêm sản phẩm mới</b>
    </div>
    <div class="card-body">
        <form action="{{ route('products.store') }}" method="post">
            @csrf
            <div class="row mb-3">
                <label for="Code" class="col-sm-2 col-form-label">Mã sản phẩm</label>
                <div class="col-sm-4">
                    <input type="text" name="Code" id="Code" class="form-control" value="{{ old('Code') }}" placeholder="VD: SP0001" />
                </div>
                <label for="Unit" class="col-sm-2 col-form-label">Đơn vị tính</label>
                <div class="col-sm-4">
                    <input type="text" name="Unit" id="Unit" class="form-control" value="{{ old('Unit') }}" placeholder="Chiếc, Cái, Hộp..." />
                </div>
            </div>
            <div class="row mb-3">
                <label for="Name" class="col-sm-2 col-form-label">Tên sản phẩm</label>
                <div class="col-sm-10">
                    <input type="text" name="Name" id="Name" class="form-control" value="{{ old('Name') }}" />
                </div>
            </div>
            <div class="row mb-3">
                <label for="FK_Category" class="col-sm-2 col-form-label">Danh mục</label>
                <div class="col-sm-10">
                    <select name="FK_Category" id="FK_Category" class="form-select">
                        @foreach ($categories as $category)
                        <option value="{{ $category->Id }}" @selected(old('FK_Category') == $category->Id)>{{ $category->Name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="row mb-3">
                <label for="ImportPrice" class="col-sm-2 col-form-label">Giá nhập</label>
                <div class="col-sm-4">
                    <input type="number" name="ImportPrice" id="ImportPrice" class="form-control" min="0" value="{{ old('ImportPrice', 0) }}" />
                </div>
                <label for="SalePrice" class="col-sm-2 col-form-label">Giá bán</label>
                <div class="col-sm-4">
                    <input type="number" name="SalePrice" id="SalePrice" class="form-control" min="0" value="{{ old('SalePrice', 0) }}" />
                </div>
            </div>
            <div class="row mb-3">
                <label for="MinStock" class="col-sm-2 col-form-label">Tồn tối thiểu</label>
                <div class="col-sm-4">
                    <input type="number" name="MinStock" id="MinStock" class="form-control" min="0" value="{{ old('MinStock', 0) }}" />
                </div>
                <div class="col-sm-6 col-form-label text-muted">Tồn kho ban đầu = 0, tăng/giảm qua phiếu nhập/xuất.</div>
            </div>
            <div class="row mb-3">
                <label for="Description" class="col-sm-2 col-form-label">Mô tả</label>
                <div class="col-sm-10">
                    <textarea name="Description" id="Description" class="form-control" rows="3">{{ old('Description') }}</textarea>
                </div>
            </div>
            <div class="text-center">
                <a href="{{ route('products.index') }}" class="btn btn-secondary">Quay lại</a>
                <input type="submit" class="btn btn-primary" value="Thêm">
            </div>
        </form>
    </div>
</div>
@endsection
