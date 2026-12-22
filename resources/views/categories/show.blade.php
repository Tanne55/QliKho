@extends('layouts.master')

@section('title', $category->Name)

@section('content')
<div class="card">
    <div class="card-header">
        <div class="row">
            <div class="col col-md-6">
                <b>Thông tin danh mục chi tiết</b>
            </div>
            <div class="col col-md-6">
                <a href="{{ route('categories.index') }}" class="btn btn-success btn-sm float-end">Xem tất cả danh mục</a>
            </div>
        </div>
    </div>
    <div class="card-body">
        <div class="row mb-3">
            <label class="col-sm-2 col-form-label"><b>Tên danh mục</b></label>
            <div class="col-sm-10 col-form-label">{{ $category->Name }}</div>
        </div>
        <div class="row mb-3">
            <label class="col-sm-2 col-form-label"><b>Mô tả</b></label>
            <div class="col-sm-10 col-form-label">{{ $category->Description }}</div>
        </div>

        <h5 class="mt-4">Sản phẩm thuộc danh mục</h5>
        <table class="table table-bordered">
            <tr>
                <th>Mã SP</th>
                <th>Tên sản phẩm</th>
                <th>ĐVT</th>
                <th class="text-end">Tồn</th>
            </tr>
            @forelse ($products as $row)
            <tr>
                <td>{{ $row->Code }}</td>
                <td><a href="{{ route('products.show', $row->Id) }}">{{ $row->Name }}</a></td>
                <td>{{ $row->Unit }}</td>
                <td class="text-end">{{ number_format($row->Quantity, 0, ',', '.') }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="4" class="text-center">Chưa có sản phẩm</td>
            </tr>
            @endforelse
        </table>
        {!! $products->links() !!}
        <a href="{{ route('categories.index') }}" class="btn btn-secondary">Quay lại</a>
    </div>
</div>
@endsection
