<?php

use App\Http\Controllers\Api\AbsenceController;
use App\Http\Controllers\Api\BalanceController;
use App\Http\Controllers\Api\EmployeeController;
use App\Http\Controllers\Api\KeyController;
use App\Http\Controllers\Api\LeaveController;
use App\Http\Controllers\ApiDocumentationController;
use App\Http\Middleware\AuthenticateApiKey;
use Illuminate\Support\Facades\Route;

/*
 * The read-only API for connected programs (T7), at /api/v1 on every address
 * of the app. No session and nobody signed in: the key names the company
 * (AuthenticateApiKey) and what may be read (api.permission).
 *
 * The second word of a route's name is the kind of data its calls are counted
 * under (App\Services\ApiUsage). Every address is described in
 * resources/openapi/v1.json: ApiDocumentationTest compares both.
 */
Route::prefix('v1')->name('api.')->group(function () {
    // The description itself holds no data: open to everyone.
    Route::get('/openapi.json', [ApiDocumentationController::class, 'file'])->middleware('throttle:60,1')->name('openapi');

    Route::middleware([AuthenticateApiKey::class, 'throttle:api'])->group(function () {
        Route::get('/key', KeyController::class)->name('key');

        Route::middleware('api.permission:employees')->group(function () {
            Route::get('/employees', [EmployeeController::class, 'index'])->name('employees.index');
            Route::get('/employees/{employee}', [EmployeeController::class, 'show'])->whereNumber('employee')->name('employees.show');
        });

        Route::middleware('api.permission:leaves')->group(function () {
            Route::get('/leaves', [LeaveController::class, 'index'])->name('leaves.index');
            Route::get('/leaves/deleted', [LeaveController::class, 'deleted'])->name('leaves.deleted');
            Route::get('/leaves/{leave}', [LeaveController::class, 'show'])->whereNumber('leave')->name('leaves.show');
        });

        Route::get('/absences', AbsenceController::class)->middleware('api.permission:absences')->name('absences');
        Route::get('/balances', BalanceController::class)->middleware('api.permission:balances')->name('balances');
    });
});
