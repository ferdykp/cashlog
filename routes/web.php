<?php

use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\GmailAuthController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\ShareTargetController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class)->middleware('throttle:60,1');
Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])->middleware('throttle:10,1');
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->middleware('throttle:20,1');
Route::get('/auth/gmail/redirect', [GmailAuthController::class, 'redirect'])->middleware('throttle:10,1');
Route::get('/auth/gmail/callback', [GmailAuthController::class, 'callback'])->middleware('throttle:20,1');
Route::post('/share-target', [ShareTargetController::class, 'store'])->middleware(['auth:web', 'throttle:10,1']);
Route::get('/share-target/{id}', [ShareTargetController::class, 'show'])->middleware('auth:web')->whereUuid('id');
Route::delete('/share-target/{id}', [ShareTargetController::class, 'destroy'])->middleware('auth:web')->whereUuid('id');
Route::get('/', function () {
    if (Auth::guard('web')->check()) {
        return redirect('/dashboard');
    }

    return view('home');
});
Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware(['signed', 'throttle:6,1'])->whereNumber('id')->name('verification.verify');
Route::view('/privacy-policy', 'privacy-policy')->name('privacy-policy');
Route::view('/{path}', 'app')->where('path', '^(?!api(?:/|$)).*');
