@extends('layouts.master')

@section('title', 'Khách hàng')

@section('content')
@php($canManage = auth()->user()->hasRole('admin', 'manager'))
<h1 class="text-primary mb-4 text-center">Quản lí khách hàng</h1>

<div class="card">
    <div class="card-header">
        <div class="row">
            <div class="col col-md-6">
                <form action="{{ route('customers.index') }}" method="get" class="d-flex gap-2">
                    <input type="text" name="search" class="form-control form-control-sm" placeholder="Tìm theo mã, tên, SĐT" value="{{ request('search') }}">
                    <input type="submit" class="btn btn-outline-primary btn-sm" value="Tìm">
                </form>
            </div>
            <div class="col col-md-6">
                @if ($canManage)
                <a href="{{ route('customers.create') }}" class="btn btn-success btn-sm float-end">Thêm khách hàng</a>
                @endif
            </div>
        </div>
    </div>
    <div class="card-body">
        <table class="table table-bordered">
            <tr>
                <th>Mã</th>
                <th>Tên khách hàng</th>
                <th>Số điện thoại</th>
                <th>Email</th>
                <th>Địa chỉ</th>
                <th>Thao tác</th>
            </tr>
            @if(count($customers) > 0)
            @foreach($customers as $row)
            <tr>
                <td>{{ $row->Code }}</td>
                <td>{{ $row->Name }}</td>
                <td>{{ $row->Phone }}</td>
                <td>{{ $row->Email }}</td>
                <td>{{ $row->Address }}</td>
                <td class="text-nowrap">
                    <form action="{{ route('customers.destroy', $row->Id) }}" method="post">
                        @csrf
                        @method('DELETE')
                        <a href="{{ route('customers.show', $row->Id) }}" class="btn btn-primary btn-sm">Xem</a>
                        @if ($canManage)
                        <a href="{{ route('customers.edit', $row->Id) }}" class="btn btn-warning btn-sm">Sửa</a>
                        <input type="submit" class="btn btn-danger btn-sm" value="Xóa" onclick="return confirm('Bạn chắc chắn muốn xóa khách hàng này?')" />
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
        {!! $customers->links() !!}
    </div>
</div>
@endsection
