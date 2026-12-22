@extends('layouts.master')

@section('title', $supplier->Name)

@section('content')
<div class="card">
    <div class="card-header">
        <div class="row">
            <div class="col col-md-6">
                <b>Thông tin nhà cung cấp chi tiết</b>
            </div>
            <div class="col col-md-6">
                <a href="{{ route('suppliers.index') }}" class="btn btn-success btn-sm float-end">Xem tất cả nhà cung cấp</a>
            </div>
        </div>
    </div>
    <div class="card-body">
        <div class="row mb-2">
            <label class="col-sm-2 col-form-label"><b>Mã</b></label>
            <div class="col-sm-10 col-form-label">{{ $supplier->Code }}</div>
        </div>
        <div class="row mb-2">
            <label class="col-sm-2 col-form-label"><b>Tên nhà cung cấp</b></label>
            <div class="col-sm-10 col-form-label">{{ $supplier->Name }}</div>
        </div>
        <div class="row mb-2">
            <label class="col-sm-2 col-form-label"><b>Số điện thoại</b></label>
            <div class="col-sm-10 col-form-label">{{ $supplier->Phone }}</div>
        </div>
        <div class="row mb-2">
            <label class="col-sm-2 col-form-label"><b>Email</b></label>
            <div class="col-sm-10 col-form-label">{{ $supplier->Email }}</div>
        </div>
        <div class="row mb-2">
            <label class="col-sm-2 col-form-label"><b>Địa chỉ</b></label>
            <div class="col-sm-10 col-form-label">{{ $supplier->Address }}</div>
        </div>

        <h5 class="mt-4">Phiếu nhập từ nhà cung cấp này</h5>
        <table class="table table-bordered">
            <tr>
                <th>Số phiếu</th>
                <th>Ngày</th>
                <th>Trạng thái</th>
                <th class="text-end">Tổng tiền</th>
            </tr>
            @forelse ($receipts as $row)
            <tr>
                <td><a href="{{ route('imports.show', $row->Id) }}">{{ $row->Code }}</a></td>
                <td>{{ $row->ReceiptDate->format('d/m/Y') }}</td>
                <td>@include('partials.status', ['status' => $row->Status])</td>
                <td class="text-end">{{ number_format($row->TotalAmount, 0, ',', '.') }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="4" class="text-center">Chưa có phiếu</td>
            </tr>
            @endforelse
        </table>
        {!! $receipts->links() !!}
        <a href="{{ route('suppliers.index') }}" class="btn btn-secondary">Quay lại</a>
    </div>
</div>
@endsection
