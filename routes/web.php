<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
});

require __DIR__.'/settings.php';
require __DIR__.'/users.php';
require __DIR__.'/partners.php';
require __DIR__.'/catalogs.php';
require __DIR__.'/courses.php';
require __DIR__.'/classes.php';
require __DIR__.'/students.php';
require __DIR__.'/enrollments.php';
require __DIR__.'/certificates.php';
require __DIR__.'/charges.php';
require __DIR__.'/reports.php';
