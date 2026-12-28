<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GoodsReceiptController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\SaleReturnController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\UserController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Route;

Route::get('/', fn (): RedirectResponse => to_route(auth()->check() ? 'dashboard' : 'login'));

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/inventory', [DashboardController::class, 'inventory'])->name('dashboard.inventory');
    Route::prefix('inventory')->group(function () {
        Route::resource('suppliers', SupplierController::class)->except('show')
            ->middlewareFor('destroy', 'can:delete-records');
        Route::resource('receipts', GoodsReceiptController::class)->except('destroy');
        Route::patch('receipts/{receipt}/post', [GoodsReceiptController::class, 'post'])->name('receipts.post');
        Route::get('adjustments/create', [StockController::class, 'create'])->name('adjustments.create');
        Route::post('adjustments', [StockController::class, 'store'])->name('adjustments.store');
        Route::get('history', [StockController::class, 'history'])->name('inventory.history');
    });
    Route::get('/dashboard/sales', [SaleController::class, 'index'])->name('dashboard.sales');
    Route::resource('sales', SaleController::class)->middlewareFor('destroy', 'can:delete-records');
    Route::patch('/sales/{sale}/cancel', [SaleController::class, 'cancel'])->name('sales.cancel');
    Route::post('/sales/{sale}/returns', SaleReturnController::class)->name('sales.returns.store');
    Route::resource('products', ProductController::class)->middlewareFor('destroy', 'can:delete-records');
    Route::resource('users', UserController::class)->middleware('can:manage-users')
        ->middlewareFor('destroy', 'can:delete-records');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
});

require __DIR__.'/auth.php';
