<?php

use App\Http\Controllers\AvatarController;
use App\Http\Controllers\MinerController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');

    Route::get('miners', [MinerController::class, 'index'])->name('miners.index');
    Route::post('miners', [MinerController::class, 'store'])->name('miners.store');
    Route::patch('miners/{miner}/pool', [MinerController::class, 'updatePool'])
        ->middleware('throttle:pool-updates')
        ->name('miners.pool.update');

    Route::post('settings/avatar', [AvatarController::class, 'store'])
        ->middleware('throttle:avatar-uploads')
        ->name('avatar.store');
    Route::get('settings/avatar', [AvatarController::class, 'show'])->name('avatar.show');
});

require __DIR__.'/settings.php';
