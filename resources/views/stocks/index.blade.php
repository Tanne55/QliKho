@extends('layouts.master')

@section('title', 'Tồn kho')

@section('content')
<h1 class="text-primary mb-4 text-center">Tồn kho</h1>

<div class="card">
    <div class="card-header">
        <form action="{{ route('stocks.index') }}" method="get" class="row g-2 align-items-center">
            <div class="col-md-4">
                <input type="text" name="search" class="form-control form-control-sm" placeholder="Tìm theo mã, tên sản phẩm" value="{{ request('search') }}">
            </div>
            <div class="col-md-3">
                <select name="category_id" class="form-select form-select-sm">
                    <option value="">-- Tất cả danh mục --</option>
                    @foreach ($categories as $category)
                    <option value="{{ $category->Id }}" @selected(request('category_id') == $category->Id)>{{ $category->Name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <div class="form-check">
                    <input type="checkbox" name="low" value="1" id="low" class="form-check-input" @checked(request('low'))>
                    <label for="low" class="form-check-label">Chỉ hàng dưới tồn tối thiểu</label>
                </div>
            </div>
            <div class="col-md-2">
                <input type="submit" class="btn btn-outline-primary btn-sm" value="Lọc">
                <a href="{{ route('stocks.index') }}" class="btn btn-outline-secondary btn-sm">Bỏ lọc</a>
            </div>
        </form>
    </div>
    <div class="card-body">
        <p>
            Tổng số lượng tồn: <b>{{ number_format($totals->Quantity ?? 0, 0, ',', '.') }}</b> —
            Giá trị tồn (theo giá nhập): <b>{{ number_format($totals->Value ?? 0, 0, ',', '.') }} đ</b>
        </p>
        <table class="table table-bordered">
            <tr>
                <th>Mã SP</th>
                <th>Tên sản phẩm</th>
                <th>Danh mục</th>
                <th>ĐVT</th>
                <th class="text-end">Tồn</th>
                <th class="text-end">Tồn tối thiểu</th>
                <th class="text-end">Giá trị</th>
                <th>Thao tác</th>
            </tr>
            @forelse ($products as $row)
            <tr class="{{ $row->isLowStock() ? 'table-danger' : '' }}">
                <td>{{ $row->Code }}</td>
                <td>{{ $row->Name }}</td>
                <td>{{ $row->category?->Name }}</td>
                <td>{{ $row->Unit }}</td>
                <td class="text-end fw-bold">{{ number_format($row->Quantity, 0, ',', '.') }}</td>
                <td class="text-end">{{ $row->MinStock }}</td>
                <td class="text-end">{{ number_format($row->Quantity * $row->ImportPrice, 0, ',', '.') }}</td>
                <td><a href="{{ route('stocks.show', $row->Id) }}" class="btn btn-primary btn-sm">Thẻ kho</a></td>
            </tr>
            @empty
            <tr>
                <td colspan="8" class="text-center">Không có dữ liệu</td>
            </tr>
            @endforelse
        </table>
        {!! $products->links() !!}
    </div>
</div>
@endsection
