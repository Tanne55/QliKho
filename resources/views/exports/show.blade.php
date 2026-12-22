@extends('layouts.master')

@section('title', 'Phiếu xuất ' . $receipt->Code)

@section('content')
@php($canApprove = auth()->user()->hasRole('admin', 'manager') && $receipt->Status === 'draft')
<div class="card">
    <div class="card-header">
        <div class="row">
            <div class="col col-md-6">
                <b>Phiếu xuất kho {{ $receipt->Code }}</b> @include('partials.status', ['status' => $receipt->Status])
            </div>
            <div class="col col-md-6 no-print">
                <a href="{{ route('exports.index') }}" class="btn btn-success btn-sm float-end">Xem tất cả phiếu xuất</a>
            </div>
        </div>
    </div>
    <div class="card-body">
        <div class="row mb-2">
            <label class="col-sm-2 col-form-label"><b>Khách hàng</b></label>
            <div class="col-sm-4 col-form-label">{{ $receipt->customer?->Code }} - {{ $receipt->customer?->Name }}</div>
            <label class="col-sm-2 col-form-label"><b>Ngày xuất</b></label>
            <div class="col-sm-4 col-form-label">{{ $receipt->ReceiptDate->format('d/m/Y') }}</div>
        </div>
        <div class="row mb-2">
            <label class="col-sm-2 col-form-label"><b>Người tạo</b></label>
            <div class="col-sm-4 col-form-label">{{ $receipt->creator?->name }}</div>
            <label class="col-sm-2 col-form-label"><b>Người duyệt</b></label>
            <div class="col-sm-4 col-form-label">
                {{ $receipt->approver?->name }} @if ($receipt->ApprovedAt) ({{ $receipt->ApprovedAt->format('d/m/Y H:i') }}) @endif
            </div>
        </div>
        <div class="row mb-3">
            <label class="col-sm-2 col-form-label"><b>Ghi chú</b></label>
            <div class="col-sm-10 col-form-label">{{ $receipt->Note }}</div>
        </div>

        <table class="table table-bordered">
            <tr>
                <th>#</th>
                <th>Mã SP</th>
                <th>Tên sản phẩm</th>
                <th>ĐVT</th>
                <th class="text-end">Số lượng</th>
                <th class="text-end">Đơn giá</th>
                <th class="text-end">Thành tiền</th>
            </tr>
            @foreach ($receipt->details as $i => $detail)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $detail->product?->Code }}</td>
                <td>{{ $detail->product?->Name }}</td>
                <td>{{ $detail->product?->Unit }}</td>
                <td class="text-end">{{ number_format($detail->Quantity, 0, ',', '.') }}</td>
                <td class="text-end">{{ number_format($detail->Price, 0, ',', '.') }}</td>
                <td class="text-end">{{ number_format($detail->Amount, 0, ',', '.') }}</td>
            </tr>
            @endforeach
            <tr>
                <th colspan="6" class="text-end">Tổng tiền</th>
                <th class="text-end">{{ number_format($receipt->TotalAmount, 0, ',', '.') }}</th>
            </tr>
        </table>

        @if ($receipt->Status === 'draft' && $shortage > 0)
        <div class="alert alert-warning no-print">{{ $shortage }} dòng không đủ tồn, chưa thể duyệt</div>
        @endif

        <div class="d-flex flex-wrap gap-2 no-print">
            <a href="{{ route('exports.index') }}" class="btn btn-secondary">Quay lại</a>
            <button type="button" class="btn btn-outline-dark" onclick="window.print()">In phiếu</button>
            @if ($canEdit)
            <a href="{{ route('exports.edit', $receipt->Id) }}" class="btn btn-warning">Sửa</a>
            <form action="{{ route('exports.destroy', $receipt->Id) }}" method="post">
                @csrf
                @method('DELETE')
                <input type="submit" class="btn btn-danger" value="Xóa" onclick="return confirm('Xóa phiếu nháp này?')" />
            </form>
            @endif
            @if ($canApprove)
            <form action="{{ route('exports.approve', $receipt->Id) }}" method="post">
                @csrf
                <input type="submit" class="btn btn-success" value="Duyệt phiếu" onclick="return confirm('Duyệt phiếu sẽ trừ tồn kho. Tiếp tục?')" />
            </form>
            <form action="{{ route('exports.cancel', $receipt->Id) }}" method="post">
                @csrf
                <input type="submit" class="btn btn-outline-danger" value="Hủy phiếu" onclick="return confirm('Hủy phiếu này?')" />
            </form>
            @endif
        </div>
    </div>
</div>
@endsection
