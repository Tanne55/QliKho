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
        @include('stocks.movements', ['movements' => $movements])
        {!! $movements->links() !!}
        <a href="{{ url()->previous() }}" class="btn btn-secondary">Quay lại</a>
    </div>
</div>
@endsection
