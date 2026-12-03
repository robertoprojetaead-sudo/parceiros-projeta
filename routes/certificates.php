<?php

use App\Http\Controllers\CertificateController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::resource('certificates', CertificateController::class)->except(['show', 'update']);

    Route::post('certificates/bulk', [CertificateController::class, 'storeBulk'])->name('certificates.store-bulk');
    Route::post('certificates/{certificate}/issue', [CertificateController::class, 'issue'])->name('certificates.issue');
    Route::post('certificates/{certificate}/cancel', [CertificateController::class, 'cancel'])->name('certificates.cancel');
    Route::get('certificates/{certificate}/download', [CertificateController::class, 'download'])->name('certificates.download');
});
