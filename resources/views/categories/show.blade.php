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

        @if (auth()->user()->hasRole('admin', 'manager') && $targets->isNotEmpty())
        <h5 class="mt-4">Gộp danh mục</h5>
        <form action="{{ route('categories.merge', $category->Id) }}" method="post" class="row g-2 mb-3">
            @csrf
            <div class="col-md-4">
                <select name="target_id" class="form-select" required>
                    <option value="">-- Chọn danh mục đích --</option>
                    @foreach ($targets as $target)
                    <option value="{{ $target->Id }}">{{ $target->Name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-8">
                <input type="submit" class="btn btn-danger" value="Gộp vào danh mục đã chọn" onclick="return confirm('Chuyển mọi sản phẩm sang danh mục đã chọn và xóa danh mục này?')">
            </div>
        </form>
        @endif

        <a href="{{ route('categories.index') }}" class="btn btn-secondary">Quay lại</a>
    </div>
</div>
@endsection
