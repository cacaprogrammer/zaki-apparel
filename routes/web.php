<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\MidtransNotificationController;

Route::get('/', function () {
    return view('landing');
})->name('home');

Route::get('/test-livewire', function () {
    return view('test-livewire');
});

Route::get('/layout-test', function () {
    return view('layout-test');
});

Route::get('/profile', function () {
    return view('profile');
})->name('profile')->middleware('auth');

Route::get('/lang/{locale}', function (string $locale) {
    if (in_array($locale, ['id', 'en'])) {
        session(['locale' => $locale]);
    }

    return redirect()->back();
})->name('lang.switch');

Route::get('/login', function () {
    return view('login');
})->name('login')->middleware('guest');

Route::get('/register', function () {
    return view('register');
})->name('register')->middleware('guest');

// ===== LOGIN DENGAN GOOGLE =====
Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])
    ->name('auth.google')->middleware('guest');

Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])
    ->name('auth.google.callback')->middleware('guest');

Route::post('/logout', function () {
    Auth::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();
    return redirect('/');
})->name('logout')->middleware('auth');

Route::get('/product/{slug}', function (string $slug) {
    return view('product-detail', ['slug' => $slug]);
})->name('product.detail');

Route::get('/wishlist', function () {
    return view('wishlist');
})->name('wishlist')->middleware('auth');


Route::get('/category/{slug?}', function (?string $slug = null) {
    return view('category', ['slug' => $slug]);
})->name('category');

Route::get('/cart', function () {
    return view('cart');
})->name('cart')->middleware('auth');

Route::get('/checkout', function () {
    return view('checkout');
})->name('checkout')->middleware('auth');

Route::get('/order/{orderId?}', function (?string $orderId = null) {
    return view('order-detail', ['orderId' => $orderId ?? 'ZA-84719']);
})->name('order.detail');

Route::get('/order/{orderId}/refund', function (string $orderId) {
    return view('refund-request', ['orderId' => $orderId]);
})->name('refund.request')->middleware('auth');

Route::get('/order/{orderId}/refund/status', function (string $orderId) {
    return view('refund-status', ['orderId' => $orderId]);
})->name('refund.status')->middleware('auth');

Route::get('/my-orders', function () {
    return view('my-orders');
})->name('my-orders')->middleware('auth');

Route::get('/address', function () {
    return view('address');
})->name('address')->middleware('auth');

Route::get('/settings', function () {
    return view('settings');
})->name('settings')->middleware('auth');

Route::get('/chat', function () {
    return view('chat');
})->name('chat')->middleware('auth');

Route::get('/notifications', function () {
    return view('notifications');
})->name('notifications')->middleware('auth');

// ===== ADMIN AUTH =====
Route::get('/admin/login', function () {
    return view('admin-login');
})->name('admin.login')->middleware('guest');

Route::get('/admin/register', function () {
    return view('admin-register');
})->name('admin.register')->middleware('guest');

Route::post('/admin/logout', function () {
    Auth::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();
    return redirect()->route('admin.login');
})->name('admin.logout')->middleware('auth');

Route::get('/admin', function () {
    if (!auth()->user()->isAdmin()) {
        abort(403);
    }
    return view('admin-dashboard');
})->name('admin.dashboard')->middleware('auth');

Route::get('/admin/products', function () {
    if (!auth()->user()->isAdmin()) {
        abort(403);
    }
    return view('admin-products');
})->name('admin.products')->middleware('auth');

Route::get('/admin/orders', function () {
    if (!auth()->user()->isAdmin()) {
        abort(403);
    }
    return view('admin-orders');
})->name('admin.orders')->middleware('auth');

Route::get('/admin/orders/{orderNumber}', function (string $orderNumber) {
    if (!auth()->user()->isAdmin()) {
        abort(403);
    }
    return view('admin-order-detail', ['orderNumber' => $orderNumber]);
})->name('admin.orders.show')->middleware('auth');

Route::get('/admin/notifications', function () {
    if (!auth()->user()->isAdmin()) {
        abort(403);
    }
    return view('admin-notifications');
})->name('admin.notifications')->middleware('auth');

Route::get('/admin/customers', function () {
    if (!auth()->user()->isAdmin()) {
        abort(403);
    }
    return view('admin-customers');
})->name('admin.customers')->middleware('auth');

Route::get('/admin/promos', function () {
    if (!auth()->user()->isAdmin()) {
        abort(403);
    }
    return view('admin-promos');
})->name('admin.promos')->middleware('auth');

Route::get('/admin/reviews', function () {
    if (!auth()->user()->isAdmin()) {
        abort(403);
    }
    return view('admin-reviews');
})->name('admin.reviews')->middleware('auth');

Route::get('/admin/chats', function () {
    if (!auth()->user()->isAdmin()) {
        abort(403);
    }
    return view('admin-chats');
})->name('admin.chats')->middleware('auth');

Route::get('/admin/contact-messages', function () {
    if (!auth()->user()->isAdmin()) {
        abort(403);
    }
    return view('admin-contact-messages');
})->name('admin.contact-messages')->middleware('auth');

Route::get('/admin/settings', function () {
    if (!auth()->user()->isAdmin()) {
        abort(403);
    }
    return view('admin-settings');
})->name('admin.settings')->middleware('auth');

Route::post('/midtrans/notification', [MidtransNotificationController::class, 'handle'])
    ->name('midtrans.notification');