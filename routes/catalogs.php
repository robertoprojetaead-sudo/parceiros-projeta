<?php

use App\Http\Controllers\BillingModalityController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CourseTypeController;
use App\Http\Controllers\SegmentController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('catalogs', [CatalogController::class, 'index'])->name('catalogs.index');

    Route::post('course-types', [CourseTypeController::class, 'store'])->name('course-types.store');
    Route::put('course-types/{courseType}', [CourseTypeController::class, 'update'])->name('course-types.update');
    Route::delete('course-types/{courseType}', [CourseTypeController::class, 'destroy'])->name('course-types.destroy');

    Route::post('billing-modalities', [BillingModalityController::class, 'store'])->name('billing-modalities.store');
    Route::put('billing-modalities/{billingModality}', [BillingModalityController::class, 'update'])->name('billing-modalities.update');
    Route::delete('billing-modalities/{billingModality}', [BillingModalityController::class, 'destroy'])->name('billing-modalities.destroy');

    Route::post('segments', [SegmentController::class, 'store'])->name('segments.store');
    Route::put('segments/{segment}', [SegmentController::class, 'update'])->name('segments.update');
    Route::delete('segments/{segment}', [SegmentController::class, 'destroy'])->name('segments.destroy');
});
