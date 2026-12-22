@extends('layouts.master')

@section('title', 'Top sản phẩm')

@section('content')
@php($fmt = fn ($n) => number_format($n, 0, ',', '.'))
@include('reports.nav')

<div class="card">
    <div class="card-header no-print">
        <form action="{{ route('reports.top-products') }}" method="get" class="row g-2 align-items-center">
            <div class="col-md-2">
                <select name="type" class="form-select form-select-sm">
                    <option value="export" @selected($type === 'export')>Xuất nhiều nhất</option>
                    <option value="import" @selected($type === 'import')>Nhập nhiều nhất</option>
                </select>
            </div>
            <div class="col-md-2">
                <input type="date" name="from" class="form-control form-control-sm" value="{{ $from }}" title="Từ ngày">
            </div>
            <div class="col-md-2">
                <input type="date" name="to" class="form-control form-control-sm" value="{{ $to }}" title="Đến ngày">
            </div>
            <div class="col-md-2">
                <select name="limit" class="form-select form-select-sm">
                    @foreach ([5, 10, 20, 50] as $n)
                    <option value="{{ $n }}" @selected($limit === $n)>Top {{ $n }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4 text-end">
                <input type="submit" class="btn btn-primary btn-sm" value="Xem báo cáo">
                @include('reports.actions')
            </div>
        </form>
    </div>
    <div class="card-body">
        <h4 class="text-center">TOP {{ $limit }} SẢN PHẨM {{ $type === 'import' ? 'NHẬP' : 'XUẤT' }} NHIỀU NHẤT</h4>
        <p class="text-center">Từ {{ date('d/m/Y', strtotime($from)) }} đến {{ date('d/m/Y', strtotime($to)) }} (phiếu đã duyệt)</p>
        <table class="table table-bordered table-sm">
            <tr>
                <th>#</th>
                <th>Mã SP</th>
                <th>Tên sản phẩm</th>
                <th>Danh mục</th>
                <th>ĐVT</th>
                <th class="text-end">Số phiếu</th>
                <th class="text-end">Số lượng</th>
                <th class="text-end">Thành tiền</th>
            </tr>
            @forelse ($rows as $i => $row)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $row->ProductCode }}</td>
                <td>{{ $row->ProductName }}</td>
                <td>{{ $row->CategoryName }}</td>
                <td>{{ $row->Unit }}</td>
                <td class="text-end">{{ $row->ReceiptCount }}</td>
                <td class="text-end">{{ $fmt($row->Quantity) }}</td>
                <td class="text-end">{{ $fmt($row->Amount) }}</td>
            </tr>
            @empty
            <tr><td colspan="8" class="text-center">Không có dữ liệu</td></tr>
            @endforelse
            <tr class="fw-bold">
                <td colspan="6" class="text-end">Tổng cộng</td>
                <td class="text-end">{{ $fmt($totals['Quantity']) }}</td>
                <td class="text-end">{{ $fmt($totals['Amount']) }}</td>
            </tr>
        </table>
    </div>
</div>
@endsection
