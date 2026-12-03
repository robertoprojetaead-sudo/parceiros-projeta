<?php

use App\Http\Controllers\StudentController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::resource('students', StudentController::class)->only(['index', 'store', 'update', 'destroy']);
});
