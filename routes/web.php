<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InventoryController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// ================== public pages ==================
Route::get('/', [HomeController::class, 'view'])->name('home');
Route::redirect('/home', '/');

// ================== authentication (laravel/ui) ==================
// Login and register open as pop-ups on the home page, so there are no separate auth pages.
Auth::routes(['reset' => false, 'confirm' => false, 'verify' => false]);

// ================== signed-in area ==================
// Every inventory screen and endpoint needs a login (before, only the inventory list did,
// so add / edit / delete crashed for guests).
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'view'])->name('dashboard');
    Route::get('/dashboard/data', [DashboardController::class, 'data'])->name('dashboard.data');

    Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
    Route::post('/inventory', [InventoryController::class, 'store'])->name('inventory.store');
    Route::get('/inventory/{inventory}', [InventoryController::class, 'show'])->name('inventory.show');
    Route::get('/inventory/{inventory}/data', [InventoryController::class, 'data'])->name('inventory.data');
    Route::patch('/inventory/{inventory}', [InventoryController::class, 'update'])->name('inventory.update');
    Route::post('/inventory/{inventory}/adjust', [InventoryController::class, 'adjust'])->name('inventory.adjust');
    Route::delete('/inventory/{inventory}', [InventoryController::class, 'destroy'])->name('inventory.destroy');
});
