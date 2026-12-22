@extends('layouts.master')

@section('title', 'Tổng quan')

@section('content')
@php($fmt = fn ($n) => number_format($n, 0, ',', '.'))
<h1 class="text-primary mb-4 text-center">Tổng quan kho</h1>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-lg-2">
        <div class="card text-center h-100"><div class="card-body">
            <div class="text-muted small">Sản phẩm</div><div class="fs-4 fw-bold">{{ $fmt($totals['Products']) }}</div>
        </div></div>
    </div>
    <div class="col-6 col-md-4 col-lg-2">
        <div class="card text-center h-100"><div class="card-body">
            <div class="text-muted small">Nhà cung cấp</div><div class="fs-4 fw-bold">{{ $fmt($totals['Suppliers']) }}</div>
        </div></div>
    </div>
    <div class="col-6 col-md-4 col-lg-2">
        <div class="card text-center h-100"><div class="card-body">
            <div class="text-muted small">Khách hàng</div><div class="fs-4 fw-bold">{{ $fmt($totals['Customers']) }}</div>
        </div></div>
    </div>
    <div class="col-6 col-md-4 col-lg-2">
        <div class="card text-center h-100"><div class="card-body">
            <div class="text-muted small">Tổng tồn</div><div class="fs-4 fw-bold">{{ $fmt($totals['TotalQuantity']) }}</div>
        </div></div>
    </div>
    <div class="col-12 col-md-8 col-lg-4">
        <div class="card text-center h-100 border-primary"><div class="card-body">
            <div class="text-muted small">Giá trị tồn kho (giá nhập)</div><div class="fs-4 fw-bold text-primary">{{ $fmt($totals['InventoryValue']) }} đ</div>
        </div></div>
    </div>
</div>

<div class="alert alert-warning">
    Chờ duyệt: <a href="{{ route('imports.index', ['status' => 'draft']) }}"><b>{{ $pending['Imports'] }}</b> phiếu nhập</a>,
    <a href="{{ route('exports.index', ['status' => 'draft']) }}"><b>{{ $pending['Exports'] }}</b> phiếu xuất</a>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><b>Nhập / xuất 6 tháng gần nhất (phiếu đã duyệt)</b></div>
            <div class="card-body">
                <table class="table table-bordered table-sm">
                    <tr>
                        <th>Tháng</th>
                        <th class="text-end">SL nhập</th>
                        <th class="text-end">Giá trị nhập</th>
                        <th class="text-end">SL xuất</th>
                        <th class="text-end">Giá trị xuất</th>
                    </tr>
                    @foreach ($monthly as $row)
                    <tr>
                        <td>{{ $row['Month'] }}</td>
                        <td class="text-end">{{ $fmt($row['ImportQuantity']) }}</td>
                        <td class="text-end">{{ $fmt($row['ImportValue']) }}</td>
                        <td class="text-end">{{ $fmt($row['ExportQuantity']) }}</td>
                        <td class="text-end">{{ $fmt($row['ExportValue']) }}</td>
                    </tr>
                    @endforeach
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><b>Tồn kho theo danh mục</b></div>
            <div class="card-body">
                <table class="table table-bordered table-sm">
                    <tr>
                        <th>Danh mục</th>
                        <th class="text-end">Số lượng</th>
                        <th class="text-end">Giá trị</th>
                    </tr>
                    @foreach ($stockByCategory as $row)
                    <tr>
                        <td>{{ $row->Name }}</td>
                        <td class="text-end">{{ $fmt($row->Quantity) }}</td>
                        <td class="text-end">{{ $fmt($row->Value) }}</td>
                    </tr>
                    @endforeach
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><b class="text-danger">Sản phẩm hết hoặc sắp hết hàng</b> <a href="{{ route('stocks.index', ['low' => 1]) }}" class="float-end">Xem tất cả</a></div>
            <div class="card-body">
                <table class="table table-bordered table-sm">
                    <tr>
                        <th>Mã SP</th>
                        <th>Tên sản phẩm</th>
                        <th class="text-end">Tồn</th>
                        <th class="text-end">Tối thiểu</th>
                    </tr>
                    @forelse ($lowStock as $row)
                    <tr>
                        <td>{{ $row->Code }}</td>
                        <td><a href="{{ route('stocks.show', $row->Id) }}">{{ $row->Name }}</a></td>
                        <td class="text-end text-danger fw-bold">{{ $row->Quantity }}</td>
                        <td class="text-end">{{ $row->MinStock }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="text-center">Không có sản phẩm nào hết hoặc sắp hết hàng</td></tr>
                    @endforelse
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><b>Top 5 sản phẩm xuất nhiều (30 ngày)</b></div>
            <div class="card-body">
                <table class="table table-bordered table-sm">
                    <tr>
                        <th>Mã SP</th>
                        <th>Tên sản phẩm</th>
                        <th class="text-end">Số lượng</th>
                        <th class="text-end">Doanh thu</th>
                    </tr>
                    @forelse ($topExport as $row)
                    <tr>
                        <td>{{ $row->Code }}</td>
                        <td>{{ $row->Name }}</td>
                        <td class="text-end">{{ $fmt($row->Quantity) }}</td>
                        <td class="text-end">{{ $fmt($row->Amount) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="text-center">Chưa có dữ liệu</td></tr>
                    @endforelse
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><b>Phiếu nhập gần đây</b> <a href="{{ route('imports.index') }}" class="float-end">Xem tất cả</a></div>
            <div class="card-body">
                <table class="table table-bordered table-sm">
                    @foreach ($recentImports as $row)
                    <tr>
                        <td><a href="{{ route('imports.show', $row->Id) }}">{{ $row->Code }}</a></td>
                        <td>{{ $row->ReceiptDate->format('d/m/Y') }}</td>
                        <td>{{ $row->supplier?->Name }}</td>
                        <td>@include('partials.status', ['status' => $row->Status])</td>
                    </tr>
                    @endforeach
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><b>Phiếu xuất gần đây</b> <a href="{{ route('exports.index') }}" class="float-end">Xem tất cả</a></div>
            <div class="card-body">
                <table class="table table-bordered table-sm">
                    @foreach ($recentExports as $row)
                    <tr>
                        <td><a href="{{ route('exports.show', $row->Id) }}">{{ $row->Code }}</a></td>
                        <td>{{ $row->ReceiptDate->format('d/m/Y') }}</td>
                        <td>{{ $row->customer?->Name }}</td>
                        <td>@include('partials.status', ['status' => $row->Status])</td>
                    </tr>
                    @endforeach
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
