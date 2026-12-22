@extends('layouts.master')

@section('title', 'Sản phẩm')

@section('content')
@php($canManage = auth()->user()->hasRole('admin', 'manager'))
<h1 class="text-primary mb-4 text-center">Quản lí sản phẩm</h1>

<div class="card">
    <div class="card-header">
        <div class="row">
            <div class="col col-md-8">
                <form action="{{ route('products.index') }}" method="get" class="d-flex gap-2">
                    <input type="text" name="search" class="form-control form-control-sm" placeholder="Tìm theo mã, tên" value="{{ request('search') }}">
                    <select name="category_id" class="form-select form-select-sm">
                        <option value="">-- Tất cả danh mục --</option>
                        @foreach ($categories as $category)
                        <option value="{{ $category->Id }}" @selected(request('category_id') == $category->Id)>{{ $category->Name }}</option>
                        @endforeach
                    </select>
                    <input type="submit" class="btn btn-outline-primary btn-sm" value="Lọc">
                </form>
            </div>
            <div class="col col-md-4">
                @if ($canManage)
                <a href="{{ route('products.create') }}" class="btn btn-success btn-sm float-end">Thêm sản phẩm</a>
                @endif
            </div>
        </div>
    </div>
    <div class="card-body">
        <table class="table table-bordered">
            <tr>
                <th>Mã SP</th>
                <th>Tên sản phẩm</th>
                <th>Danh mục</th>
                <th>ĐVT</th>
                <th class="text-end">Giá nhập</th>
                <th class="text-end">Giá bán</th>
                <th class="text-end">Tồn</th>
                <th>Thao tác</th>
            </tr>
            @if(count($products) > 0)
            @foreach($products as $row)
            <tr>
                <td>{{ $row->Code }}</td>
                <td>{{ $row->Name }}</td>
                <td>{{ $row->category?->Name }}</td>
                <td>{{ $row->Unit }}</td>
                <td class="text-end">{{ number_format($row->ImportPrice, 0, ',', '.') }}</td>
                <td class="text-end">{{ number_format($row->SalePrice, 0, ',', '.') }}</td>
                <td class="text-end {{ $row->isLowStock() ? 'text-danger fw-bold' : '' }}">{{ number_format($row->Quantity, 0, ',', '.') }}</td>
                <td class="text-nowrap">
                    <form action="{{ route('products.destroy', $row->Id) }}" method="post">
                        @csrf
                        @method('DELETE')
                        <a href="{{ route('products.show', $row->Id) }}" class="btn btn-primary btn-sm">Xem</a>
                        @if ($canManage)
                        <a href="{{ route('products.edit', $row->Id) }}" class="btn btn-warning btn-sm">Sửa</a>
                        <input type="submit" class="btn btn-danger btn-sm" value="Xóa" onclick="return confirm('Bạn chắc chắn muốn xóa sản phẩm này?')" />
                        @endif
                    </form>
                </td>
            </tr>
            @endforeach
            @else
            <tr>
                <td colspan="8" class="text-center">Không có dữ liệu</td>
            </tr>
            @endif
        </table>
        {!! $products->links() !!}
    </div>
</div>
@endsection
