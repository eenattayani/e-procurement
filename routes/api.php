<?php

use App\Domain\Integration\Enums\ApiScope;
use App\Http\Api\OpenApi;
use App\Http\Controllers\Api\V1\BudgetWriteController;
use App\Http\Controllers\Api\V1\ItemWriteController;
use App\Http\Controllers\Api\V1\OpenApiController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\TokenController;
use App\Http\Middleware\LimitFailedApiLogins;
use App\Support\Modules\Module;
use Illuminate\Support\Facades\Route;

// Persetujuan dan penawaran sengaja tidak tersedia lewat API (K-162).
Route::prefix('v1')->name('api.v1.')->whereNumber('id')
    ->middleware(['module:'.Module::RestApi->value, LimitFailedApiLogins::class, 'auth:sanctum', 'throttle:api'])
    ->group(function (): void {
        Route::get('token', TokenController::class)->middleware('scope')->name('token');
        Route::get('openapi.json', OpenApiController::class)->middleware('scope')->name('openapi');

        foreach (OpenApi::READABLE as $path => $controller) {
            $module = $controller::module();
            Route::middleware(['scope:'.$controller::scope()->value, ...($module === null ? [] : ['module:'.$module->value])])->group(function () use ($path, $controller): void {
                Route::get($path, [$controller, 'index'])->name("{$path}.index");
                Route::get("{$path}/{id}", [$controller, 'show'])->name("{$path}.show");
            });
        }

        Route::middleware('scope:'.ApiScope::ItemsWrite->value)->group(function (): void {
            Route::post('items', [ItemWriteController::class, 'store'])->name('items.store');
            Route::patch('items/{id}', [ItemWriteController::class, 'update'])->name('items.update');
        });
        Route::middleware('scope:'.ApiScope::BudgetsWrite->value)->group(function (): void {
            Route::post('budgets', [BudgetWriteController::class, 'store'])->name('budgets.store');
            Route::put('budgets/{id}/allocation', [BudgetWriteController::class, 'allocate'])->name('budgets.allocate');
        });
        Route::post('invoices/{id}/payments', [PaymentController::class, 'store'])->middleware('scope:'.ApiScope::PaymentsWrite->value)->name('payments.store');
    });
