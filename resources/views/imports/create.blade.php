@extends('layouts.master')

@section('title', 'Tạo phiếu nhập')

@section('content')
<div class="card">
    <div class="card-header">
        <b>Tạo phiếu nhập kho</b>
    </div>
    <div class="card-body">
        <form action="{{ route('imports.store') }}" method="post">
            @csrf
            <div class="row mb-3">
                <label for="FK_Supplier" class="col-sm-2 col-form-label">Nhà cung cấp</label>
                <div class="col-sm-4">
                    <select name="FK_Supplier" id="FK_Supplier" class="form-select">
                        <option value="">-- Chọn nhà cung cấp --</option>
                        @foreach ($suppliers as $supplier)
                        <option value="{{ $supplier->Id }}" @selected(old('FK_Supplier') == $supplier->Id)>{{ $supplier->Code }} - {{ $supplier->Name }}</option>
                        @endforeach
                    </select>
                </div>
                <label for="ReceiptDate" class="col-sm-2 col-form-label">Ngày nhập</label>
                <div class="col-sm-4">
                    <input type="date" name="ReceiptDate" id="ReceiptDate" class="form-control" value="{{ old('ReceiptDate', date('Y-m-d')) }}" />
                </div>
            </div>
            <div class="row mb-3">
                <label for="Note" class="col-sm-2 col-form-label">Ghi chú</label>
                <div class="col-sm-10">
                    <input type="text" name="Note" id="Note" class="form-control" value="{{ old('Note') }}" />
                </div>
            </div>

            @include('imports.details')

            <div class="text-center">
                <a href="{{ route('imports.index') }}" class="btn btn-secondary">Quay lại</a>
                <input type="submit" class="btn btn-primary" value="Lưu phiếu nháp">
            </div>
        </form>
    </div>
</div>
@endsection
