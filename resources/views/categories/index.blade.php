@extends('layouts.master')

@section('title', 'Danh mục')

@section('content')
@php($canManage = auth()->user()->hasRole('admin', 'manager'))
<h1 class="text-primary mb-4 text-center">Quản lí danh mục sản phẩm</h1>

<div class="card">
    <div class="card-header">
        <div class="row">
            <div class="col col-md-6">
                <form action="{{ route('categories.index') }}" method="get" class="d-flex gap-2">
                    <input type="text" name="search" class="form-control form-control-sm" placeholder="Tìm theo tên" value="{{ request('search') }}">
                    <input type="submit" class="btn btn-outline-primary btn-sm" value="Tìm">
                </form>
            </div>
            <div class="col col-md-6">
                @if ($canManage)
                <a href="{{ route('categories.create') }}" class="btn btn-success btn-sm float-end">Thêm danh mục</a>
                @endif
            </div>
        </div>
    </div>
    <div class="card-body">
        <table class="table table-bordered">
            <tr>
                <th>Mã</th>
                <th>Tên danh mục</th>
                <th>Mô tả</th>
                <th>Số sản phẩm</th>
                <th>Thao tác</th>
            </tr>
            @if(count($categories) > 0)
            @foreach($categories as $row)
            <tr>
                <td>{{ $row->Id }}</td>
                <td>{{ $row->Name }}</td>
                <td>{{ $row->Description }}</td>
                <td>{{ $row->products_count }}</td>
                <td>
                    <form action="{{ route('categories.destroy', $row->Id) }}" method="post">
                        @csrf
                        @method('DELETE')
                        <a href="{{ route('categories.show', $row->Id) }}" class="btn btn-primary btn-sm">Xem chi tiết</a>
                        @if ($canManage)
                        <a href="{{ route('categories.edit', $row->Id) }}" class="btn btn-warning btn-sm">Sửa</a>
                        <input type="submit" class="btn btn-danger btn-sm" value="Xóa" onclick="return confirm('Bạn chắc chắn muốn xóa danh mục này?')" />
                        @endif
                    </form>
                </td>
            </tr>
            @endforeach
            @else
            <tr>
                <td colspan="5" class="text-center">Không có dữ liệu</td>
            </tr>
            @endif
        </table>
        {!! $categories->links() !!}
    </div>
</div>
@endsection
