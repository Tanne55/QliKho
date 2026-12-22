@extends('layouts.master')

@section('title', 'Thẻ kho ' . $product->Code)

@section('content')
<div class="card">
    <div class="card-header">
        <div class="row">
            <div class="col col-md-8">
                <b>Thẻ kho: {{ $product->Code }} - {{ $product->Name }}</b>
            </div>
            <div class="col col-md-4">
                <a href="{{ route('stocks.index') }}" class="btn btn-success btn-sm float-end">Xem tồn kho</a>
            </div>
        </div>
    </div>
    <div class="card-body">
        <p>Tồn hiện tại: <b>{{ number_format($product->Quantity, 0, ',', '.') }}</b> {{ $product->Unit }} (tối thiểu {{ $product->MinStock }})</p>
        @if (auth()->user()->hasRole('admin', 'manager'))
        <form action="{{ route('stocks.adjust', $product->Id) }}" method="post" class="row g-2 mb-3">
            @csrf
            <div class="col-md-3">
                <input type="number" name="Quantity" class="form-control form-control-sm" placeholder="Số lượng thực tế" value="{{ old('Quantity') }}" required>
            </div>
            <div class="col-md-7">
                <input type="text" name="Reason" class="form-control form-control-sm" placeholder="Lý do kiểm kê" value="{{ old('Reason') }}" maxlength="255" required>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-info btn-sm w-100">Kiểm kê</button>
            </div>
        </form>
        @endif
        @include('stocks.movements', ['movements' => $movements])
        {!! $movements->links() !!}
        <a href="{{ url()->previous() }}" class="btn btn-secondary">Quay lại</a>
    </div>
</div>
@endsection
