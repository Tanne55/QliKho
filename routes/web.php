<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExportReceiptController;
use App\Http\Controllers\ImportReceiptController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Controller trả về view / redirect()->with('success'), phân quyền bằng middleware 'role:...'.
| Nhóm admin + manager phải khai báo TRƯỚC nhóm xem chung, để /products/create
| không bị route /products/{product} (show) bắt mất.
|
*/

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/change-password', [AuthController::class, 'editPassword'])->name('password.edit');
    Route::put('/change-password', [AuthController::class, 'updatePassword'])->name('password.update');

    // Chỉ Admin
    Route::middleware('role:admin')->group(function () {
        Route::resource('users', UserController::class);
        Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
    });

    // Admin + Quản lý kho
    Route::middleware('role:admin,manager')->group(function () {
        Route::resource('categories', CategoryController::class)->except(['index', 'show']);
        Route::resource('suppliers', SupplierController::class)->except(['index', 'show']);
        Route::resource('customers', CustomerController::class)->except(['index', 'show']);
        Route::resource('products', ProductController::class)->except(['index', 'show']);
        Route::post('categories/{category}/merge', [CategoryController::class, 'merge'])->name('categories.merge');
        Route::post('stocks/{product}/adjust', [StockController::class, 'adjust'])->name('stocks.adjust');

        Route::post('imports/{import}/approve', [ImportReceiptController::class, 'approve'])->name('imports.approve');
        Route::post('imports/{import}/cancel', [ImportReceiptController::class, 'cancel'])->name('imports.cancel');
        Route::post('exports/{export}/approve', [ExportReceiptController::class, 'approve'])->name('exports.approve');
        Route::post('exports/{export}/cancel', [ExportReceiptController::class, 'cancel'])->name('exports.cancel');

        Route::get('reports', [ReportController::class, 'inventory'])->name('reports.inventory');
        Route::get('reports/import-export', [ReportController::class, 'importExport'])->name('reports.import-export');
        Route::get('reports/stock-card', [ReportController::class, 'stockCard'])->name('reports.stock-card');
        Route::get('reports/top-products', [ReportController::class, 'topProducts'])->name('reports.top-products');
    });

    // Mọi role: Admin, Quản lý kho, Nhân viên
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    Route::resource('categories', CategoryController::class)->only(['index', 'show']);
    Route::resource('suppliers', SupplierController::class)->only(['index', 'show']);
    Route::resource('customers', CustomerController::class)->only(['index', 'show']);
    Route::resource('products', ProductController::class)->only(['index', 'show']);

    Route::get('stocks', [StockController::class, 'index'])->name('stocks.index');
    Route::get('stocks/{product}', [StockController::class, 'show'])->name('stocks.show');

    // Nhân viên được tạo / sửa / xóa phiếu nháp của mình (kiểm tra trong controller)
    Route::resource('imports', ImportReceiptController::class);
    Route::resource('exports', ExportReceiptController::class);
});
