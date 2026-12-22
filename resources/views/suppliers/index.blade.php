@extends('layouts.master')

@section('title', 'Nhà cung cấp')

@section('content')
@php($canManage = auth()->user()->hasRole('admin', 'manager'))
<h1 class="text-primary mb-4 text-center">Quản lí nhà cung cấp</h1>

<div class="card">
    <div class="card-header">
        <div class="row">
            <div class="col col-md-6">
                <form action="{{ route('suppliers.index') }}" method="get" class="d-flex gap-2">
                    <input type="text" name="search" class="form-control form-control-sm" placeholder="Tìm theo mã, tên, SĐT" value="{{ request('search') }}">
                    <input type="submit" class="btn btn-outline-primary btn-sm" value="Tìm">
                </form>
            </div>
            <div class="col col-md-6">
                @if ($canManage)
                <a href="{{ route('suppliers.create') }}" class="btn btn-success btn-sm float-end">Thêm nhà cung cấp</a>
                @endif
            </div>
        </div>
    </div>
    <div class="card-body">
        <table class="table table-bordered">
            <tr>
                <th>Mã</th>
                <th>Tên nhà cung cấp</th>
                <th>Số điện thoại</th>
                <th>Email</th>
                <th>Địa chỉ</th>
                <th>Thao tác</th>
            </tr>
            @if(count($suppliers) > 0)
            @foreach($suppliers as $row)
            <tr>
                <td>{{ $row->Code }}</td>
                <td>{{ $row->Name }}</td>
                <td>{{ $row->Phone }}</td>
                <td>{{ $row->Email }}</td>
                <td>{{ $row->Address }}</td>
                <td class="text-nowrap">
                    <form action="{{ route('suppliers.destroy', $row->Id) }}" method="post">
                        @csrf
                        @method('DELETE')
                        <a href="{{ route('suppliers.show', $row->Id) }}" class="btn btn-primary btn-sm">Xem</a>
                        @if ($canManage)
                        <a href="{{ route('suppliers.edit', $row->Id) }}" class="btn btn-warning btn-sm">Sửa</a>
                        <input type="submit" class="btn btn-danger btn-sm" value="Xóa" onclick="return confirm('Bạn chắc chắn muốn xóa nhà cung cấp này?')" />
                        @endif
                    </form>
                </td>
            </tr>
            @endforeach
            @else
            <tr>
                <td colspan="6" class="text-center">Không có dữ liệu</td>
            </tr>
            @endif
        </table>
        {!! $suppliers->links() !!}
    </div>
</div>
@endsection
