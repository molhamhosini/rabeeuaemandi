<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\StripeWebhookController;
use Illuminate\Support\Facades\Route;

Route::get('/', [SiteController::class, 'home'])->name('home');
Route::get('/menu', [SiteController::class, 'menu'])->name('menu');
Route::get('/branches', [SiteController::class, 'branches'])->name('branches');
Route::get('/checkout', [SiteController::class, 'checkout'])->name('checkout');
foreach (\App\Support\Pages::PATHS as $slug => $path) {
    Route::get('/'.$path, [SiteController::class, 'page'])->defaults('slug', $slug)->name('page.'.$slug);
}
Route::post('/checkout', [SiteController::class, 'placeOrder'])->middleware('throttle:10,1')->name('checkout.store');
Route::get('/order/{order}', [SiteController::class, 'order'])->middleware('throttle:60,1')->name('order.show');
Route::post('/stripe/webhook', StripeWebhookController::class)->name('stripe.webhook');

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('login', [Admin\AuthController::class, 'show'])->name('login');
    Route::post('login', [Admin\AuthController::class, 'login'])->middleware('throttle:5,1');
    Route::post('logout', [Admin\AuthController::class, 'logout'])->name('logout');

    Route::middleware(['auth', 'admin'])->group(function () {
        Route::get('/', [Admin\DashboardController::class, 'index'])->middleware('owner:dashboard')->name('dashboard');
        Route::get('poll', [Admin\DashboardController::class, 'poll'])->name('poll');
        Route::get('board', [Admin\OrderController::class, 'board'])->name('board');
        Route::post('pause', [Admin\OrderController::class, 'pause'])->middleware('owner:pause')->name('pause');
        Route::post('delivery', [Admin\OrderController::class, 'delivery'])->middleware('owner:pause')->name('delivery');
        Route::get('orders', [Admin\OrderController::class, 'index'])->middleware('owner:history')->name('orders');
        Route::get('orders/{order}', [Admin\OrderController::class, 'show'])->name('orders.show');
        Route::get('orders/{order}/ticket', [Admin\OrderController::class, 'ticket'])->name('orders.ticket');
        Route::patch('orders/{order}', [Admin\OrderController::class, 'update'])->name('orders.update');
        // branch accounts see only what the owner gave them; settings, branches and accounts stay with the owner
        Route::middleware('owner:menu')->group(function () {
            Route::get('menu', [Admin\MenuController::class, 'index'])->name('menu');
            Route::get('items/create', [Admin\MenuController::class, 'create'])->name('items.create');
            Route::post('items', [Admin\MenuController::class, 'store'])->name('items.store');
            Route::get('items/{item}/edit', [Admin\MenuController::class, 'edit'])->name('items.edit');
            Route::put('items/{item}', [Admin\MenuController::class, 'update'])->name('items.update');
            Route::patch('items/{item}/toggle', [Admin\MenuController::class, 'toggle'])->name('items.toggle');
            Route::patch('items/{item}/hide-today', [Admin\MenuController::class, 'hideToday'])->name('items.hide_today');
            Route::delete('items/{item}', [Admin\MenuController::class, 'destroy'])->name('items.destroy');
        });
        Route::middleware('owner:areas')->group(function () {
            Route::get('areas', [Admin\AreaController::class, 'index'])->name('areas');
            Route::put('areas', [Admin\AreaController::class, 'update'])->name('areas.update');
            Route::put('areas/rules', [Admin\AreaController::class, 'rules'])->name('areas.rules');
        });
        Route::middleware('owner:pages')->group(function () {
            Route::get('pages', [Admin\PagesController::class, 'index'])->name('pages');
            Route::put('pages', [Admin\PagesController::class, 'update'])->name('pages.update');
        });
        Route::middleware('owner')->group(function () {
            Route::get('media', [Admin\MediaController::class, 'index'])->name('media');
            Route::put('media', [Admin\MediaController::class, 'update'])->name('media.update');
            Route::get('settings', [Admin\SettingsController::class, 'index'])->name('settings');
            Route::put('settings', [Admin\SettingsController::class, 'update'])->name('settings.update');
            Route::match(['post', 'put'], 'settings/stripe-test', [Admin\SettingsController::class, 'stripeTest'])->name('settings.stripe-test');
            Route::get('branches', [Admin\BranchController::class, 'index'])->name('branches');
            Route::put('branches/{branch}', [Admin\BranchController::class, 'update'])->name('branches.update');
            Route::get('accounts', [Admin\AccountController::class, 'index'])->name('accounts');
            Route::post('accounts', [Admin\AccountController::class, 'store'])->name('accounts.store');
            Route::put('accounts/{user}', [Admin\AccountController::class, 'update'])->name('accounts.update');
            Route::delete('accounts/{user}', [Admin\AccountController::class, 'destroy'])->name('accounts.destroy');
        });
    });
});
