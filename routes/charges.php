<?php

use App\Http\Controllers\ChargeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::resource('charges', ChargeController::class)->only(['index', 'edit', 'update', 'destroy']);

    Route::post('charges/{charge}/refresh-status', [ChargeController::class, 'refreshStatus'])->name('charges.refresh-status');
    Route::post('charges/{charge}/release', [ChargeController::class, 'release'])->name('charges.release');
    Route::get('charges/{charge}/report', [ChargeController::class, 'report'])->name('charges.report');
    Route::post('charges/{charge}/recalculate', [ChargeController::class, 'recalculate'])->name('charges.recalculate');
    Route::post('charges/{charge}/resend', [ChargeController::class, 'resend'])->name('charges.resend');
    Route::post('enrollments/{enrollment}/charge', [ChargeController::class, 'generateFromEnrollment'])->name('charges.generate-from-enrollment');
    Route::post('classes/{schoolClass}/charge', [ChargeController::class, 'generateFromSchoolClass'])->name('charges.generate-from-class');
    Route::post('classes/{schoolClass}/charges/bulk', [ChargeController::class, 'generateBulk'])->name('charges.generate-bulk');
});
