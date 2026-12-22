@extends('layouts.master')

@section('title', 'Người dùng')

@section('content')
<h1 class="text-primary mb-4 text-center">Quản lí người dùng</h1>

<div class="card">
    <div class="card-header">
        <div class="row">
            <div class="col col-md-8">
                <form action="{{ route('users.index') }}" method="get" class="d-flex gap-2">
                    <input type="text" name="search" class="form-control form-control-sm" placeholder="Tìm theo tên, email" value="{{ request('search') }}">
                    <select name="role_id" class="form-select form-select-sm">
                        <option value="">-- Tất cả quyền --</option>
                        @foreach ($roles as $role)
                        <option value="{{ $role->Id }}" @selected(request('role_id') == $role->Id)>{{ $role->Name }}</option>
                        @endforeach
                    </select>
                    <input type="submit" class="btn btn-outline-primary btn-sm" value="Lọc">
                </form>
            </div>
            <div class="col col-md-4">
                <a href="{{ route('users.create') }}" class="btn btn-success btn-sm float-end">Thêm người dùng</a>
            </div>
        </div>
    </div>
    <div class="card-body">
        <table class="table table-bordered">
            <tr>
                <th>Mã</th>
                <th>Họ tên</th>
                <th>Email</th>
                <th>Số điện thoại</th>
                <th>Quyền</th>
                <th>Trạng thái</th>
                <th>Thao tác</th>
            </tr>
            @forelse ($users as $row)
            <tr>
                <td>{{ $row->id }}</td>
                <td>{{ $row->name }}</td>
                <td>{{ $row->email }}</td>
                <td>{{ $row->Phone }}</td>
                <td>{{ $row->role?->Name }}</td>
                <td>@if ($row->IsActive) <span class="badge bg-success">Hoạt động</span> @else <span class="badge bg-danger">Đã khóa</span> @endif</td>
                <td class="text-nowrap">
                    <form action="{{ route('users.destroy', $row->id) }}" method="post">
                        @csrf
                        @method('DELETE')
                        <a href="{{ route('users.show', $row->id) }}" class="btn btn-primary btn-sm">Xem</a>
                        <a href="{{ route('users.edit', $row->id) }}" class="btn btn-warning btn-sm">Sửa</a>
                        @if ($row->id !== auth()->id())
                        <input type="submit" class="btn btn-danger btn-sm" value="Xóa" onclick="return confirm('Bạn chắc chắn muốn xóa người dùng này?')" />
                        @endif
                    </form>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="7" class="text-center">Không có dữ liệu</td>
            </tr>
            @endforelse
        </table>
        {!! $users->links() !!}
    </div>
</div>
@endsection
