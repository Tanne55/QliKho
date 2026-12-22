@extends('layouts.master')

@section('title', 'Sửa phiếu nhập ' . $receipt->Code)

@section('content')
<div class="card">
    <div class="card-header">
        <b>Sửa phiếu nhập {{ $receipt->Code }}</b>
    </div>
    <div class="card-body">
        <form action="{{ route('imports.update', $receipt->Id) }}" method="post">
            @csrf
            @method('PUT')
            <div class="row mb-3">
                <label for="FK_Supplier" class="col-sm-2 col-form-label">Nhà cung cấp</label>
                <div class="col-sm-4">
                    <select name="FK_Supplier" id="FK_Supplier" class="form-select">
                        @foreach ($suppliers as $supplier)
                        <option value="{{ $supplier->Id }}" @selected(old('FK_Supplier', $receipt->FK_Supplier) == $supplier->Id)>{{ $supplier->Code }} - {{ $supplier->Name }}</option>
                        @endforeach
                    </select>
                </div>
                <label for="ReceiptDate" class="col-sm-2 col-form-label">Ngày nhập</label>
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

            @include('imports.details')

            <div class="text-center">
                <a href="{{ route('imports.show', $receipt->Id) }}" class="btn btn-secondary">Quay lại</a>
                <input type="submit" class="btn btn-primary" value="Cập nhật">
            </div>
        </form>
    </div>
</div>
@endsection
