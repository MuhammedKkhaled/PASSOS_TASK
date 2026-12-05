<?php

use App\Enums\TokenAbility;
use App\Http\Controllers\Api\V1\ReadingBatchController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::middleware(['auth:sanctum', 'tenant.token'])->group(function (): void {
        Route::post('readings/batch', ReadingBatchController::class)
            ->middleware(['abilities:'.TokenAbility::ReadingsWrite->value, 'throttle:readings-batch'])
            ->name('readings.batch');
    });
});
