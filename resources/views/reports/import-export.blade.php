@extends('layouts.master')

@section('title', 'Báo cáo nhập xuất tồn')

@section('content')
@php($fmt = fn ($n) => number_format($n, 0, ',', '.'))
@include('reports.nav')

<div class="card">
    <div class="card-header no-print">
        <form action="{{ route('reports.import-export') }}" method="get" class="row g-2 align-items-center">
            <div class="col-md-2">
                <input type="date" name="from" class="form-control form-control-sm" value="{{ $from }}" title="Từ ngày">
            </div>
            <div class="col-md-2">
                <input type="date" name="to" class="form-control form-control-sm" value="{{ $to }}" title="Đến ngày">
            </div>
            <div class="col-md-3">
                <select name="category_id" class="form-select form-select-sm">
                    <option value="">-- Tất cả danh mục --</option>
                    @foreach ($categories as $category)
                    <option value="{{ $category->Id }}" @selected(request('category_id') == $category->Id)>{{ $category->Name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-5 text-end">
                <input type="submit" class="btn btn-primary btn-sm" value="Xem báo cáo">
                @include('reports.actions')
            </div>
        </form>
    </div>
    <div class="card-body">
        <h4 class="text-center">BÁO CÁO NHẬP - XUẤT - TỒN</h4>
        <p class="text-center">Từ {{ date('d/m/Y', strtotime($from)) }} đến {{ date('d/m/Y', strtotime($to)) }}</p>
        <table class="table table-bordered table-sm">
            <tr>
                <th>Mã SP</th>
                <th>Tên sản phẩm</th>
                <th>Danh mục</th>
                <th>ĐVT</th>
                <th class="text-end">Tồn đầu</th>
                <th class="text-end">Nhập</th>
                <th class="text-end">Xuất</th>
                <th class="text-end">Tồn cuối</th>
                <th class="text-end">Giá trị tồn cuối</th>
            </tr>
            @forelse ($rows as $row)
            <tr>
                <td>{{ $row->ProductCode }}</td>
                <td>{{ $row->ProductName }}</td>
                <td>{{ $row->CategoryName }}</td>
                <td>{{ $row->Unit }}</td>
                <td class="text-end">{{ $fmt($row->Opening) }}</td>
                <td class="text-end">{{ $fmt($row->QtyIn) }}</td>
                <td class="text-end">{{ $fmt($row->QtyOut) }}</td>
                <td class="text-end">{{ $fmt($row->Closing) }}</td>
                <td class="text-end">{{ $fmt($row->ClosingValue) }}</td>
            </tr>
            @empty
            <tr><td colspan="9" class="text-center">Không có dữ liệu</td></tr>
            @endforelse
            <tr class="fw-bold">
                <td colspan="4" class="text-end">Tổng cộng</td>
                <td class="text-end">{{ $fmt($totals['Opening']) }}</td>
                <td class="text-end">{{ $fmt($totals['QtyIn']) }}</td>
                <td class="text-end">{{ $fmt($totals['QtyOut']) }}</td>
                <td class="text-end">{{ $fmt($totals['Closing']) }}</td>
                <td class="text-end">{{ $fmt($totals['ClosingValue']) }}</td>
            </tr>
        </table>
    </div>
</div>
@endsection
