<?php

use App\Http\Controllers\Admin\CareerController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\GeneratorController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('dashboard', [GeneratorController::class, 'index'])->name('dashboard');

    Route::get('generator', [GeneratorController::class, 'index'])->name('generator.index');
    Route::post('generator/settings', [GeneratorController::class, 'updateSettings'])->name('generator.settings');
    Route::post('generator/logo', [GeneratorController::class, 'uploadLogo'])->name('generator.logo.store');
    Route::delete('generator/logo', [GeneratorController::class, 'resetLogo'])->name('generator.logo.destroy');
    Route::post('generator/character', [GeneratorController::class, 'uploadCharacter'])->name('generator.character.store');
    Route::delete('generator/character', [GeneratorController::class, 'resetCharacter'])->name('generator.character.destroy');
    Route::post('generator/modules', [GeneratorController::class, 'storeModule'])->name('generator.modules.store');
    Route::put('generator/modules/{module}', [GeneratorController::class, 'updateModule'])->name('generator.modules.update');
    Route::patch('generator/modules/{module}/toggle', [GeneratorController::class, 'toggleModule'])->name('generator.modules.toggle');
    Route::delete('generator/modules/{module}', [GeneratorController::class, 'destroyModule'])->name('generator.modules.destroy');
    Route::post('generator/import', [GeneratorController::class, 'import'])->name('generator.import');
    Route::post('generator/reset', [GeneratorController::class, 'reset'])->name('generator.reset');

    Route::middleware('admin')->prefix('admin')->name('admin.')->group(function () {
        Route::resource('users', UserController::class)->except(['show', 'create', 'edit']);
        Route::resource('careers', CareerController::class)->except(['show', 'create', 'edit']);
    });
});

require __DIR__.'/settings.php';
