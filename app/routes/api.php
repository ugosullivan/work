<?php

use App\Http\Controllers\Api\ConfirmShiftController;
use App\Http\Controllers\Api\HubController;
use App\Http\Controllers\Api\WidgetController;
use App\Http\Middleware\EnsureHubToken;
use App\Http\Middleware\EnsureWidgetToken;
use Illuminate\Support\Facades\Route;

// All prefixed with /api by bootstrap/app.php.

// Read by the hub (me.ugosullivan.com).
Route::prefix('hub')
    ->middleware([EnsureHubToken::class, 'throttle:60,1'])
    ->controller(HubController::class)
    ->group(function () {
        Route::get('/summary', 'summary');
        Route::get('/jobs', 'jobs');
        Route::get('/shifts', 'shifts');
        Route::get('/totals', 'totals');
    });

// Read by the iPhone widget, with its own token.
Route::get('/widget/summary', [WidgetController::class, 'summary'])
    ->middleware([EnsureWidgetToken::class, 'throttle:30,1']);

// "Worked as scheduled" on a shift reminder. The signed URL is the credential.
Route::post('/shifts/{shift}/confirm', ConfirmShiftController::class)
    ->middleware(['signed', 'throttle:10,1'])
    ->name('shifts.confirm');
