@extends('layouts.master')

@section('title', $product->Name)

@section('content')
<div class="card">
    <div class="card-header">
        <div class="row">
            <div class="col col-md-6">
                <b>Thông tin sản phẩm chi tiết</b>
            </div>
            <div class="col col-md-6">
                <a href="{{ route('products.index') }}" class="btn btn-success btn-sm float-end">Xem tất cả sản phẩm</a>
            </div>
        </div>
    </div>
    <div class="card-body">
        <div class="row mb-2">
            <label class="col-sm-2 col-form-label"><b>Mã sản phẩm</b></label>
            <div class="col-sm-4 col-form-label">{{ $product->Code }}</div>
            <label class="col-sm-2 col-form-label"><b>Danh mục</b></label>
            <div class="col-sm-4 col-form-label">{{ $product->category?->Name }}</div>
        </div>
        <div class="row mb-2">
            <label class="col-sm-2 col-form-label"><b>Tên sản phẩm</b></label>
            <div class="col-sm-4 col-form-label">{{ $product->Name }}</div>
            <label class="col-sm-2 col-form-label"><b>Đơn vị tính</b></label>
            <div class="col-sm-4 col-form-label">{{ $product->Unit }}</div>
        </div>
        <div class="row mb-2">
            <label class="col-sm-2 col-form-label"><b>Giá nhập</b></label>
            <div class="col-sm-4 col-form-label">{{ number_format($product->ImportPrice, 0, ',', '.') }}</div>
            <label class="col-sm-2 col-form-label"><b>Giá bán</b></label>
            <div class="col-sm-4 col-form-label">{{ number_format($product->SalePrice, 0, ',', '.') }}</div>
        </div>
        <div class="row mb-2">
            <label class="col-sm-2 col-form-label"><b>Tồn hiện tại</b></label>
            <div class="col-sm-4 col-form-label">
                {{ number_format($product->Quantity, 0, ',', '.') }}
                @if ($product->isLowStock()) <span class="badge bg-danger">Sắp hết hàng</span> @endif
            </div>
            <label class="col-sm-2 col-form-label"><b>Tồn tối thiểu</b></label>
            <div class="col-sm-4 col-form-label">{{ $product->MinStock }}</div>
        </div>
        <div class="row mb-2">
            <label class="col-sm-2 col-form-label"><b>Mô tả</b></label>
            <div class="col-sm-10 col-form-label">{{ $product->Description }}</div>
        </div>

        <h5 class="mt-4">10 lần nhập/xuất gần nhất <a href="{{ route('stocks.show', $product->Id) }}" class="btn btn-outline-primary btn-sm ms-2">Xem thẻ kho đầy đủ</a></h5>
        @include('stocks.movements', ['movements' => $movements])
        <a href="{{ route('products.index') }}" class="btn btn-secondary">Quay lại</a>
    </div>
</div>
@endsection
