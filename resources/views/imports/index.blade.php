@extends('layouts.master')

@section('title', 'Phiếu nhập')

@section('content')
<h1 class="text-primary mb-4 text-center">Phiếu nhập kho</h1>

<div class="card">
    <div class="card-header">
        <div class="row">
            <div class="col col-md-10">
                <form action="{{ route('imports.index') }}" method="get" class="row g-2">
                    <div class="col-md-3">
                        <input type="text" name="search" class="form-control form-control-sm" placeholder="Số phiếu" value="{{ request('search') }}">
                    </div>
                    <div class="col-md-3">
                        <select name="status" class="form-select form-select-sm">
                            <option value="">-- Tất cả trạng thái --</option>
                            @foreach (\App\Services\StockService::STATUS_LABELS as $value => $label)
                            <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <input type="date" name="from" class="form-control form-control-sm" value="{{ request('from') }}" title="Từ ngày">
                    </div>
                    <div class="col-md-2">
                        <input type="date" name="to" class="form-control form-control-sm" value="{{ request('to') }}" title="Đến ngày">
                    </div>
                    <div class="col-md-2">
                        <input type="submit" class="btn btn-outline-primary btn-sm" value="Lọc">
                    </div>
                </form>
            </div>
            <div class="col col-md-2">
                <a href="{{ route('imports.create') }}" class="btn btn-success btn-sm float-end">Tạo phiếu nhập</a>
            </div>
        </div>
    </div>
    <div class="card-body">
        <table class="table table-bordered">
            <tr>
                <th>Số phiếu</th>
                <th>Ngày nhập</th>
                <th>Nhà cung cấp</th>
                <th>Người tạo</th>
                <th class="text-end">Tổng tiền</th>
                <th>Trạng thái</th>
                <th>Thao tác</th>
            </tr>
            @forelse ($receipts as $row)
            <tr>
                <td>{{ $row->Code }}</td>
                <td>{{ $row->ReceiptDate->format('d/m/Y') }}</td>
                <td>{{ $row->supplier?->Name }}</td>
                <td>{{ $row->creator?->name }}</td>
                <td class="text-end">{{ number_format($row->TotalAmount, 0, ',', '.') }}</td>
                <td>@include('partials.status', ['status' => $row->Status])</td>
                <td><a href="{{ route('imports.show', $row->Id) }}" class="btn btn-primary btn-sm">Xem chi tiết</a></td>
            </tr>
            @empty
            <tr>
                <td colspan="7" class="text-center">Không có dữ liệu</td>
            </tr>
            @endforelse
        </table>
        {!! $receipts->links() !!}
    </div>
</div>
@endsection
