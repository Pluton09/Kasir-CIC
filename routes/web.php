<?php

use App\Http\Controllers\Api\MenuController;
use App\Http\Controllers\Api\TransactionController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\MenuManagementController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\TenantController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
});

Route::post('/logout', [LoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function () {
    Route::redirect('/', '/kasir')->name('home');

    Route::view('/kasir', 'cashier')->name('kasir');
    Route::get('/riwayat', [HistoryController::class, 'index'])->name('riwayat');

    Route::get('/akun/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('/akun/password', [PasswordController::class, 'update'])->name('password.update');

    Route::get('/kelola', [TenantController::class, 'index'])->name('tenants.index');
    Route::post('/kelola/tenants', [TenantController::class, 'store'])->name('tenants.store');
    Route::patch('/kelola/tenants/{tenant}', [TenantController::class, 'update'])->name('tenants.update');
    Route::post('/kelola/tenants/{tenant}/toggle', [TenantController::class, 'toggle'])->name('tenants.toggle');

    Route::get('/kelola/menu', [MenuManagementController::class, 'index'])->name('menus.index');
    Route::patch('/kelola/menu/{menu}/harga', [MenuManagementController::class, 'updatePrice'])->name('menus.price');

    Route::get('/kelola/stok', [StockController::class, 'index'])->name('stocks.index');
    Route::post('/kelola/stok/{menu}/restock', [StockController::class, 'restock'])->name('stocks.restock');
    Route::post('/kelola/stok/{menu}/opname', [StockController::class, 'opname'])->name('stocks.opname');
    Route::post('/kelola/stok/{menu}/toggle', [StockController::class, 'toggle'])->name('stocks.toggle');

    Route::get('/kelola/audit', [AuditController::class, 'index'])->name('audit.index');

    // JSON route berada di group web agar session auth + CSRF Laravel aktif.
    Route::get('/api/menus', [MenuController::class, 'index'])->name('api.menus.index');
    Route::post('/api/transactions', [TransactionController::class, 'store'])->name('api.transactions.store');
});
