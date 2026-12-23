<?php

use App\Http\Controllers\Admin\AccessController;
use App\Http\Controllers\Admin\LogController;
use App\Http\Controllers\Admin\WorkflowSetupController;
use App\Http\Controllers\AssetController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\RequestController;
use App\Http\Controllers\TaskController;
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
    Route::post('/inventory/{inventory}/count', [InventoryController::class, 'count'])->name('inventory.count');
    Route::delete('/inventory/{inventory}', [InventoryController::class, 'destroy'])->name('inventory.destroy');

    // ================== Tasks inbox ==================
    Route::get('/tasks', [TaskController::class, 'view'])->name('tasks.index');
    Route::get('/tasks/data', [TaskController::class, 'data'])->name('tasks.data');

    // ================== Requests (approvals) ==================
    Route::get('/requests', [RequestController::class, 'index'])->name('requests.index');
    Route::get('/requests/list', [RequestController::class, 'list'])->name('requests.list');
    Route::get('/requests/counts', [RequestController::class, 'countsJson'])->name('requests.counts');
    Route::get('/requests/{workflowRequest}', [RequestController::class, 'show'])->name('requests.show');
    Route::get('/requests/{workflowRequest}/data', [RequestController::class, 'data'])->name('requests.data');
    Route::post('/requests/{workflowRequest}/act', [RequestController::class, 'act'])->name('requests.act');
    Route::post('/requests/{workflowRequest}/cancel', [RequestController::class, 'cancel'])->name('requests.cancel');
    Route::post('/requests/{workflowRequest}/resubmit', [RequestController::class, 'resubmit'])->name('requests.resubmit');

    // ================== Assets ==================
    Route::get('/assets', [AssetController::class, 'index'])->name('assets.index');
    Route::post('/assets', [AssetController::class, 'store'])->name('assets.store');
    Route::get('/assets/{asset}', [AssetController::class, 'show'])->name('assets.show');
    Route::get('/assets/{asset}/data', [AssetController::class, 'data'])->name('assets.data');
    Route::post('/assets/{asset}/damage', [AssetController::class, 'damage'])->name('assets.damage');
    Route::post('/assets/{asset}/dispose', [AssetController::class, 'dispose'])->name('assets.dispose');

    // ================== Team & roles (Employer: roles.manage) ==================
    Route::middleware('can:roles.manage')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/access', [AccessController::class, 'view'])->name('access');
        Route::get('/access/data', [AccessController::class, 'data'])->name('access.data');
        Route::post('/roles', [AccessController::class, 'storeRole'])->name('roles.store');
        Route::patch('/roles/{role}', [AccessController::class, 'updateRole'])->name('roles.update');
        Route::delete('/roles/{role}', [AccessController::class, 'destroyRole'])->name('roles.destroy');
        Route::patch('/users/{user}', [AccessController::class, 'updateUser'])->name('users.update');
    });

    // ================== Transaction log (logs.view; scope by reports-to) ==================
    Route::middleware('can:logs.view')->prefix('admin/logs')->name('admin.logs.')->group(function () {
        Route::get('/', [LogController::class, 'view'])->name('index');
        Route::get('/data', [LogController::class, 'data'])->name('data');
        Route::get('/export', [LogController::class, 'export'])->name('export');
    });

    // ================== Workflow setup (workflow.manage) ==================
    Route::middleware('can:workflow.manage')->prefix('admin/workflows')->name('admin.workflows.')->group(function () {
        Route::get('/', [WorkflowSetupController::class, 'view'])->name('index');
        Route::get('/data', [WorkflowSetupController::class, 'data'])->name('data');
        Route::patch('/limit', [WorkflowSetupController::class, 'saveLimit'])->name('limit');
        Route::get('/{process}/data', [WorkflowSetupController::class, 'show'])->name('show');
        Route::put('/{process}/draft', [WorkflowSetupController::class, 'saveDraft'])->name('draft');
        Route::delete('/{process}/draft', [WorkflowSetupController::class, 'discard'])->name('discard');
        Route::post('/{process}/publish', [WorkflowSetupController::class, 'publish'])->name('publish');
        Route::post('/{process}/versions/{version}/copy', [WorkflowSetupController::class, 'copy'])->name('copy');
    });
});
