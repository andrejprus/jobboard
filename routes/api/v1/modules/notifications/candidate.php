<?php

use App\Http\Controllers\Notifications\Candidate\NotificationController;
use App\Http\Controllers\Notifications\NotificationPreferencesController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');

Route::middleware('can:settings.own')->group(function () {
    Route::get('/notifications/preferences', [NotificationPreferencesController::class, 'show'])->name('notifications.preferences.show');
    Route::patch('/notifications/preferences', [NotificationPreferencesController::class, 'update'])->name('notifications.preferences.update');
});

Route::patch('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');

Route::patch('/notifications/{id}/read', [NotificationController::class, 'read'])->where(RouteId::constraints('id'))->name('notifications.read');
