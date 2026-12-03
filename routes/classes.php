<?php

use App\Http\Controllers\SchoolClassController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::resource('classes', SchoolClassController::class)
        ->parameter('classes', 'schoolClass')
        ->only(['index', 'show', 'store', 'update', 'destroy']);

    Route::post('classes/{schoolClass}/complete', [SchoolClassController::class, 'complete'])->name('classes.complete');
});
