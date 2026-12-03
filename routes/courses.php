<?php

use App\Http\Controllers\CourseController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::resource('courses', CourseController::class)->only(['index', 'store', 'update', 'destroy']);
});
