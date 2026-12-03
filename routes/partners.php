<?php

use App\Http\Controllers\PartnerController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::resource('partners', PartnerController::class)->only(['index', 'store', 'update', 'destroy']);
});
