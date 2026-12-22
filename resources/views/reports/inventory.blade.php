@extends('layouts.master')

@section('title', 'Báo cáo tồn kho')

@section('content')
@php($fmt = fn ($n) => number_format($n, 0, ',', '.'))
@include('reports.nav')

<div class="card">
    <div class="card-header no-print">
        <form action="{{ route('reports.inventory') }}" method="get" class="row g-2 align-items-center">
            <div class="col-md-4">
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
            <div class="col-md-5 text-end">
                <input type="submit" class="btn btn-primary btn-sm" value="Xem báo cáo">
                @include('reports.actions')
            </div>
        </form>
    </div>
    <div class="card-body">
        <h4 class="text-center">BÁO CÁO TỒN KHO</h4>
        <p class="text-center">Ngày {{ date('d/m/Y') }}</p>
        <table class="table table-bordered table-sm">
            <tr>
                <th>Mã SP</th>
                <th>Tên sản phẩm</th>
                <th>Danh mục</th>
                <th>ĐVT</th>
                <th class="text-end">Tồn</th>
                <th class="text-end">Tối thiểu</th>
                <th class="text-end">Giá nhập</th>
                <th class="text-end">Giá trị</th>
            </tr>
            @forelse ($rows as $row)
            <tr class="{{ $row->Quantity < $row->MinStock ? 'table-danger' : '' }}">
                <td>{{ $row->ProductCode }}</td>
                <td>{{ $row->ProductName }}</td>
                <td>{{ $row->CategoryName }}</td>
                <td>{{ $row->Unit }}</td>
                <td class="text-end">{{ $fmt($row->Quantity) }}</td>
                <td class="text-end">{{ $row->MinStock }}</td>
                <td class="text-end">{{ $fmt($row->ImportPrice) }}</td>
                <td class="text-end">{{ $fmt($row->Value) }}</td>
            </tr>
            @empty
            <tr><td colspan="8" class="text-center">Không có dữ liệu</td></tr>
            @endforelse
            <tr class="fw-bold">
                <td colspan="4" class="text-end">Tổng cộng</td>
                <td class="text-end">{{ $fmt($totals['Quantity']) }}</td>
                <td colspan="2"></td>
                <td class="text-end">{{ $fmt($totals['Value']) }}</td>
            </tr>
        </table>
    </div>
</div>
@endsection
