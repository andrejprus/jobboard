<?php

use App\Http\Controllers\Notifications\Employer\ActivityController;
use App\Http\Controllers\Notifications\NotificationPreferencesController;
use Illuminate\Support\Facades\Route;

Route::get('/notifications', [ActivityController::class, 'index'])->name('notifications');

Route::middleware('can:settings.own')->group(function () {
    Route::get('/notifications/preferences', [NotificationPreferencesController::class, 'show'])->name('notifications.preferences.show');
    Route::patch('/notifications/preferences', [NotificationPreferencesController::class, 'update'])->name('notifications.preferences.update');
});

Route::patch('/notifications/read-all', [ActivityController::class, 'readAll'])->name('notifications.read-all');

Route::patch('/notifications/{notification}/read', [ActivityController::class, 'read'])->where('notification', '(application|event|task|notice)-[0-9]+')->name('notifications.read');
