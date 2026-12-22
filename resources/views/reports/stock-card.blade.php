@extends('layouts.master')

@section('title', 'Thẻ kho')

@section('content')
@php($fmt = fn ($n) => number_format($n, 0, ',', '.'))
@include('reports.nav')

<div class="card">
    <div class="card-header no-print">
        <form action="{{ route('reports.stock-card') }}" method="get" class="row g-2 align-items-center">
            <div class="col-md-4">
                <select name="product_id" class="form-select form-select-sm" required>
                    <option value="">-- Chọn sản phẩm --</option>
                    @foreach ($products as $item)
                    <option value="{{ $item->Id }}" @selected(request('product_id') == $item->Id)>{{ $item->Code }} - {{ $item->Name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <input type="date" name="from" class="form-control form-control-sm" value="{{ $from }}" title="Từ ngày">
            </div>
            <div class="col-md-2">
                <input type="date" name="to" class="form-control form-control-sm" value="{{ $to }}" title="Đến ngày">
            </div>
            <div class="col-md-4 text-end">
                <input type="submit" class="btn btn-primary btn-sm" value="Xem thẻ kho">
                @if ($product) @include('reports.actions') @endif
            </div>
        </form>
    </div>
    <div class="card-body">
        @if (!$product)
        <p class="text-center text-muted my-4">Chọn sản phẩm để xem thẻ kho.</p>
        @else
        <h4 class="text-center">THẺ KHO</h4>
        <p class="text-center mb-1">Sản phẩm: <b>{{ $product->Code }} - {{ $product->Name }}</b> ({{ $product->Unit }}, {{ $product->category?->Name }})</p>
        <p class="text-center">Từ {{ date('d/m/Y', strtotime($from)) }} đến {{ date('d/m/Y', strtotime($to)) }}</p>
        <table class="table table-bordered table-sm">
            <tr>
                <th>Ngày</th>
                <th>Số phiếu</th>
                <th>Loại</th>
                <th class="text-end">Nhập</th>
                <th class="text-end">Xuất</th>
                <th class="text-end">Tồn</th>
            </tr>
            <tr class="table-secondary">
                <td colspan="5"><b>Tồn đầu kỳ</b></td>
                <td class="text-end"><b>{{ $fmt($opening) }}</b></td>
            </tr>
            @foreach ($rows as $row)
            <tr>
                <td>{{ date('d/m/Y', strtotime($row->MovementDate)) }}</td>
                <td>{{ $row->RefCode }}</td>
                <td>{{ $row->Type }}</td>
                <td class="text-end">{{ $row->QtyIn ?: '' }}</td>
                <td class="text-end">{{ $row->QtyOut ?: '' }}</td>
                <td class="text-end">{{ $fmt($row->Balance) }}</td>
            </tr>
            @endforeach
            <tr class="fw-bold">
                <td colspan="3" class="text-end">Cộng phát sinh / Tồn cuối kỳ</td>
                <td class="text-end">{{ $fmt($totals['QtyIn']) }}</td>
                <td class="text-end">{{ $fmt($totals['QtyOut']) }}</td>
                <td class="text-end">{{ $fmt($totals['Closing']) }}</td>
            </tr>
        </table>
        @endif
    </div>
</div>
@endsection
