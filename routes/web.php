<?php

use HoangPhamDev\LaravelQuickAdmin\Http\Controllers\AdminMenuController;
use HoangPhamDev\LaravelQuickAdmin\Http\Controllers\AdminNotificationController;
use HoangPhamDev\LaravelQuickAdmin\Http\Controllers\AdminProfileController;
use HoangPhamDev\LaravelQuickAdmin\Http\Controllers\AdminSearchController;
use HoangPhamDev\LaravelQuickAdmin\Http\Controllers\AdminSessionController;
use HoangPhamDev\LaravelQuickAdmin\Http\Controllers\ManageAdminsController;
use HoangPhamDev\LaravelQuickAdmin\Http\Middleware\AuthenticateAdmin;
use HoangPhamDev\LaravelQuickAdmin\Http\Middleware\IsolateAdminInertiaRequests;
use HoangPhamDev\LaravelQuickAdmin\Services\AdminMenu;
use HoangPhamDev\LaravelQuickAdmin\Support\AdminAccount;
use Illuminate\Support\Facades\Route;
use Inertia\Middleware as InertiaMiddleware;

Route::prefix(config('lqa.prefix'))
    ->middleware([...config('lqa.middleware'), IsolateAdminInertiaRequests::class])
    ->withoutMiddleware(InertiaMiddleware::class)
    ->name('lqa.')
    ->group(function (): void {
        Route::get('/login', [AdminSessionController::class, 'create'])->name('login');
        Route::post('/login', [AdminSessionController::class, 'store'])->name('login.store');
        Route::fallback([AdminSessionController::class, 'missing'])->name('missing');
        Route::middleware(AuthenticateAdmin::class)->group(function (): void {
            Route::get('/', [AdminSessionController::class, 'dashboard'])->name('dashboard');
            Route::get('/search', AdminSearchController::class)->name('search');
            Route::post('/logout', [AdminSessionController::class, 'destroy'])->name('logout');
            Route::get('/profile', [AdminProfileController::class, 'edit'])->name('profile');
            Route::patch('/profile', [AdminProfileController::class, 'update'])->name('profile.update');
            Route::put('/profile/password', [AdminProfileController::class, 'password'])->name('profile.password');
            Route::prefix('notifications')->name('notifications.')->controller(AdminNotificationController::class)
                ->group(function (): void {
                    Route::get('/', 'index')->name('index');
                    Route::patch('/read-all', 'readAll')->name('read-all');
                    Route::patch('/{notification}/read', 'read')->whereUuid('notification')->name('read');
                    Route::post('/{notification}/open', 'open')->whereUuid('notification')->name('open');
                });
        });
        Route::middleware(AuthenticateAdmin::class.':'.AdminAccount::MANAGE)
            ->prefix('admins')->name('admins.')->controller(ManageAdminsController::class)
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{admin}/edit', 'edit')->whereNumber('admin')->name('edit');
                Route::patch('/{admin}', 'update')->whereNumber('admin')->name('update');
                Route::delete('/{admin}', 'destroy')->whereNumber('admin')->name('destroy');
            });
        Route::middleware(AuthenticateAdmin::class.':'.AdminMenu::MANAGE)
            ->prefix('menu')->name('menu.')->controller(AdminMenuController::class)
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::patch('/reorder', 'reorder')->name('reorder');
                Route::get('/export', 'export')->name('export');
                Route::post('/import', 'import')->name('import');
                Route::patch('/{item}', 'update')->whereNumber('item')->name('update');
                Route::delete('/{item}', 'destroy')->whereNumber('item')->name('destroy');
            });
    });
