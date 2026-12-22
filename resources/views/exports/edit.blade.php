@extends('layouts.master')

@section('title', 'Sửa phiếu xuất ' . $receipt->Code)

@section('content')
<div class="card">
    <div class="card-header">
        <b>Sửa phiếu xuất {{ $receipt->Code }}</b>
    </div>
    <div class="card-body">
        <form action="{{ route('exports.update', $receipt->Id) }}" method="post">
            @csrf
            @method('PUT')
            <div class="row mb-3">
                <label for="FK_Customer" class="col-sm-2 col-form-label">Khách hàng</label>
                <div class="col-sm-4">
                    <select name="FK_Customer" id="FK_Customer" class="form-select">
                        @foreach ($customers as $customer)
                        <option value="{{ $customer->Id }}" @selected(old('FK_Customer', $receipt->FK_Customer) == $customer->Id)>{{ $customer->Code }} - {{ $customer->Name }}</option>
                        @endforeach
                    </select>
                </div>
                <label for="ReceiptDate" class="col-sm-2 col-form-label">Ngày xuất</label>
                <div class="col-sm-4">
                    <input type="date" name="ReceiptDate" id="ReceiptDate" class="form-control" value="{{ old('ReceiptDate', $receipt->ReceiptDate->format('Y-m-d')) }}" />
                </div>
            </div>
            <div class="row mb-3">
                <label for="Note" class="col-sm-2 col-form-label">Ghi chú</label>
                <div class="col-sm-10">
                    <input type="text" name="Note" id="Note" class="form-control" value="{{ old('Note', $receipt->Note) }}" />
                </div>
            </div>

            @include('exports.details')

            <div class="text-center">
                <a href="{{ route('exports.show', $receipt->Id) }}" class="btn btn-secondary">Quay lại</a>
                <input type="submit" class="btn btn-primary" value="Cập nhật">
            </div>
        </form>
    </div>
</div>
@endsection
