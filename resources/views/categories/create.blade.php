@extends('layouts.master')

@section('title', 'Thêm danh mục')

@section('content')
<div class="card">
    <div class="card-header">
        <b>Thêm danh mục mới</b>
    </div>
    <div class="card-body">
        <form action="{{ route('categories.store') }}" method="post">
            @csrf
            <div class="row mb-3">
                <label for="Name" class="col-sm-2 col-form-label">Tên danh mục</label>
                <div class="col-sm-10">
                    <input type="text" name="Name" id="Name" class="form-control" value="{{ old('Name') }}" />
                </div>
            </div>
            <div class="row mb-3">
                <label for="Description" class="col-sm-2 col-form-label">Mô tả</label>
                <div class="col-sm-10">
                    <input type="text" name="Description" id="Description" class="form-control" value="{{ old('Description') }}" />
                </div>
            </div>
            <div class="text-center">
                <a href="{{ route('categories.index') }}" class="btn btn-secondary">Quay lại</a>
                <input type="submit" class="btn btn-primary" value="Thêm">
            </div>
        </form>
    </div>
</div>
@endsection
