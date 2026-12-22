@extends('layouts.master')

@section('title', 'Nhật ký')

@section('content')
<h1 class="text-primary mb-4 text-center">Nhật ký hệ thống</h1>

<div class="card">
    <div class="card-body">
        <table class="table table-bordered">
            <tr>
                <th>Thời gian</th>
                <th>Người thực hiện</th>
                <th>Thao tác</th>
                <th>Bảng</th>
                <th>Mã bản ghi</th>
                <th>Giá trị cũ</th>
                <th>Giá trị mới</th>
            </tr>
            @forelse ($logs as $row)
            <tr>
                <td class="text-nowrap">{{ $row->CreatedAt?->format('d/m/Y H:i:s') }}</td>
                <td>{{ $row->actor?->name ?? ($row->FK_Actor ? "#{$row->FK_Actor}" : '') }}</td>
                <td>{{ $row->Action }}</td>
                <td>{{ $row->TableName }}</td>
                <td>{{ $row->RecordId }}</td>
                <td>{{ $row->OldValue }}</td>
                <td>{{ $row->NewValue }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="7" class="text-center">Không có dữ liệu</td>
            </tr>
            @endforelse
        </table>
        {!! $logs->links() !!}
    </div>
</div>
@endsection
