<?php

use App\Enums\Localization\TranslationPermission;
use App\Http\Controllers\TranslationManagement\MachineTranslationController;
use Illuminate\Support\Facades\Route;

Route::middleware('can:'.TranslationPermission::MachineTranslate->value)
    ->prefix('translation-workspace/machine')->name('translation-workspace.machine.')
    ->group(function (): void {
        Route::get('/providers', [MachineTranslationController::class, 'providers'])->name('providers');
        Route::get('/tasks', [MachineTranslationController::class, 'index'])->name('index');
        Route::post('/preview', [MachineTranslationController::class, 'preview'])->middleware('throttle:20,1,translation-preview')->name('preview');
        Route::prefix('tasks/{task}')->where(['task' => '[1-9][0-9]{0,17}'])->group(function (): void {
            Route::get('/', [MachineTranslationController::class, 'show'])->name('show');
            Route::post('/confirm', [MachineTranslationController::class, 'confirm'])->name('confirm');
            Route::post('/process', [MachineTranslationController::class, 'process'])->middleware('throttle:20,1,translation-process')->name('process');
            Route::post('/pause', [MachineTranslationController::class, 'pause'])->name('pause');
            Route::post('/resume', [MachineTranslationController::class, 'resume'])->name('resume');
            Route::post('/retry', [MachineTranslationController::class, 'retry'])->name('retry');
        });
    });
