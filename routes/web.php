<?php

use App\Http\Controllers\Admin\AccessController;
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

    // ================== Team & roles (Employer: roles.manage) ==================
    Route::middleware('can:roles.manage')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/access', [AccessController::class, 'view'])->name('access');
        Route::get('/access/data', [AccessController::class, 'data'])->name('access.data');
        Route::post('/roles', [AccessController::class, 'storeRole'])->name('roles.store');
        Route::patch('/roles/{role}', [AccessController::class, 'updateRole'])->name('roles.update');
        Route::delete('/roles/{role}', [AccessController::class, 'destroyRole'])->name('roles.destroy');
        Route::patch('/users/{user}', [AccessController::class, 'updateUser'])->name('users.update');
        Route::patch('/settings', [AccessController::class, 'updateSettings'])->name('settings.update');
    });
});
