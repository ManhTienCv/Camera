<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\User\ChatController as UserChatController;

// MoMo User Return Callback Route (Bypass SPA to process transaction state)
Route::get('/payment/momo/callback', [PaymentController::class, 'handleMomoCallback'])->name('payment.momo.callback');

// Google OAuth 2.0 Routes
Route::get('/auth/google/redirect', [\App\Http\Controllers\Api\GoogleAuthController::class, 'redirectToGoogle'])->name('auth.google.redirect');
Route::get('/auth/google/callback', [\App\Http\Controllers\Api\GoogleAuthController::class, 'handleGoogleCallback'])->name('auth.google.callback');
Route::get('/api/v1/auth/google/redirect', [\App\Http\Controllers\Api\GoogleAuthController::class, 'redirectToGoogle']);
Route::get('/api/v1/auth/google/callback', [\App\Http\Controllers\Api\GoogleAuthController::class, 'handleGoogleCallback']);

// Lab 07: User Chat Routes
Route::prefix('user')->name('user.')->group(function () {
    Route::post('/chat/send', [UserChatController::class, 'send'])->name('chat.send');
    Route::get('/chat/messages', [UserChatController::class, 'getMessages'])->name('chat.messages');
});

// Health Check Routes for Render / Cloud Orchestrators (Fast 200 OK)
Route::get('/health', fn () => response('OK', 200)->header('Content-Type', 'text/plain'));
Route::get('/healthz', fn () => response('OK', 200)->header('Content-Type', 'text/plain'));
Route::get('/up', fn () => response('OK', 200)->header('Content-Type', 'text/plain'));
Route::get('/ping', fn () => response('pong', 200)->header('Content-Type', 'text/plain'));

// Main React SPA Entrypoint (loại trừ đường dẫn /api/* để tránh nuốt API 404 thành redirect 302)
Route::get('/{any?}', function () {
    if (!file_exists(public_path('build/manifest.json'))) {
        $frontendUrl = env('FRONTEND_URL', 'https://camera-manhtien.vercel.app');
        $query = request()->getQueryString() ? '?' . request()->getQueryString() : '';
        $path = request()->path() === '/' ? '' : '/' . request()->path();
        return redirect(rtrim($frontendUrl, '/') . $path . $query);
    }
    return view('app');
})->where('any', '^(?!api(?:/|$)).*$');

