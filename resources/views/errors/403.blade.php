@extends('layouts.master')

@section('title', 'Không có quyền')

@section('content')
<div class="card text-center">
    <div class="card-body py-5">
        <h1 class="display-4 text-danger">403</h1>
        <p class="lead">{{ $exception->getMessage() ?: 'Bạn không có quyền thực hiện chức năng này' }}</p>
        <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('dashboard') }}" class="btn btn-secondary">Quay lại</a>
        <a href="{{ route('dashboard') }}" class="btn btn-primary">Về trang tổng quan</a>
    </div>
</div>
@endsection
