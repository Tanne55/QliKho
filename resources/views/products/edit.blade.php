@extends('layouts.master')

@section('title', 'Sửa sản phẩm')

@section('content')
<div class="card">
    <div class="card-header">
        <b>Sửa thông tin sản phẩm</b>
    </div>
    <div class="card-body">
        <form action="{{ route('products.update', $product->Id) }}" method="post">
            @csrf
            @method('PUT')
            <div class="row mb-3">
                <label for="Code" class="col-sm-2 col-form-label">Mã sản phẩm</label>
                <div class="col-sm-4">
                    <input type="text" name="Code" id="Code" class="form-control" value="{{ old('Code', $product->Code) }}" />
                </div>
                <label for="Unit" class="col-sm-2 col-form-label">Đơn vị tính</label>
                <div class="col-sm-4">
                    <input type="text" name="Unit" id="Unit" class="form-control" value="{{ old('Unit', $product->Unit) }}" />
                </div>
            </div>
            <div class="row mb-3">
                <label for="Name" class="col-sm-2 col-form-label">Tên sản phẩm</label>
                <div class="col-sm-10">
                    <input type="text" name="Name" id="Name" class="form-control" value="{{ old('Name', $product->Name) }}" />
                </div>
            </div>
            <div class="row mb-3">
                <label for="FK_Category" class="col-sm-2 col-form-label">Danh mục</label>
                <div class="col-sm-10">
                    <select name="FK_Category" id="FK_Category" class="form-select">
                        @foreach ($categories as $category)
                        <option value="{{ $category->Id }}" @selected(old('FK_Category', $product->FK_Category) == $category->Id)>{{ $category->Name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="row mb-3">
                <label for="ImportPrice" class="col-sm-2 col-form-label">Giá nhập</label>
                <div class="col-sm-4">
                    <input type="number" name="ImportPrice" id="ImportPrice" class="form-control" min="0" value="{{ old('ImportPrice', $product->ImportPrice) }}" />
                </div>
                <label for="SalePrice" class="col-sm-2 col-form-label">Giá bán</label>
                <div class="col-sm-4">
                    <input type="number" name="SalePrice" id="SalePrice" class="form-control" min="0" value="{{ old('SalePrice', $product->SalePrice) }}" />
                </div>
            </div>
            <div class="row mb-3">
                <label for="MinStock" class="col-sm-2 col-form-label">Tồn tối thiểu</label>
                <div class="col-sm-4">
                    <input type="number" name="MinStock" id="MinStock" class="form-control" min="0" value="{{ old('MinStock', $product->MinStock) }}" />
                </div>
                <div class="col-sm-6 col-form-label">Tồn hiện tại: <b>{{ number_format($product->Quantity, 0, ',', '.') }}</b> {{ $product->Unit }}</div>
            </div>
            <div class="row mb-3">
                <label for="Description" class="col-sm-2 col-form-label">Mô tả</label>
                <div class="col-sm-10">
                    <textarea name="Description" id="Description" class="form-control" rows="3">{{ old('Description', $product->Description) }}</textarea>
                </div>
            </div>
            <div class="text-center">
                <a href="{{ route('products.index') }}" class="btn btn-secondary">Quay lại</a>
                <input type="submit" class="btn btn-primary" value="Sửa">
            </div>
        </form>
    </div>
</div>
@endsection
