<?php

use App\Http\Controllers\AccessController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\EntryController;
use App\Http\Controllers\LoanController;
use App\Http\Controllers\PartnerController;
use App\Http\Controllers\TwoFactorController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->withoutMiddleware('web')->name('login');

$portalRoutes = function (): void {
    Route::get('/state', [AccountController::class, 'state']);
    Route::post('/two-factor/challenge', [TwoFactorController::class, 'challenge'])->middleware('throttle:two-factor');
    Route::middleware('throttle:10,1')->group(function () {
        Route::post('/login', [AccountController::class, 'login']);
        Route::post('/register', [AccountController::class, 'register']);
        Route::post('/demo', [AccountController::class, 'demo']);
        Route::post('/invitation', [AccessController::class, 'inspect']);
    });
    Route::middleware('auth')->group(function () {
        Route::post('/logout', [AccountController::class, 'logout']);
        Route::post('/profile', [AccountController::class, 'profile'])->middleware('throttle:10,1');
        Route::prefix('two-factor')->middleware('throttle:two-factor')->group(function () {
            Route::post('/setup', [TwoFactorController::class, 'setup']);
            Route::post('/confirm', [TwoFactorController::class, 'confirm']);
            Route::post('/manage', [TwoFactorController::class, 'manage']);
        });
        Route::post('/join', [AccessController::class, 'join'])->middleware('throttle:10,1');
        Route::post('/partner', [PartnerController::class, 'manage'])->middleware('throttle:10,1');
        Route::post('/partner/accept', [PartnerController::class, 'accept'])->middleware('throttle:10,1');
        Route::post('/loans', [LoanController::class, 'store']);
        Route::get('/documents/jaar', [DocumentController::class, 'combined'])->middleware('throttle:40,1');
        Route::prefix('loans/{loan}')->whereNumber('loan')->group(function () {
            Route::post('/', [LoanController::class, 'update']);
            Route::delete('/', [LoanController::class, 'destroy']);
            Route::patch('/depot', [LoanController::class, 'depot']);
            Route::patch('/entries/{id}', [EntryController::class, 'amend'])->whereNumber('id');
            Route::post('/change', [LoanController::class, 'change']);
            Route::post('/access', [AccessController::class, 'manage']);
            Route::post('/entries', [EntryController::class, 'store']);
            Route::patch('/entries/{id}/gift-period', [EntryController::class, 'assignGift'])->whereNumber('id');
            Route::post('/confirm', [EntryController::class, 'confirm']);
            Route::delete('/entries/{id}', [EntryController::class, 'destroy'])->whereNumber('id');
            Route::get('/documents/{type}', [DocumentController::class, 'download'])->middleware('throttle:40,1');
        });
    });
};

Route::prefix('api')->group($portalRoutes);
Route::prefix('api/pwa')->group($portalRoutes);
