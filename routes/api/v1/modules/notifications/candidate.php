<?php

use App\Http\Controllers\Notifications\Candidate\NotificationController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');

Route::patch('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');

Route::patch('/notifications/{id}/read', [NotificationController::class, 'read'])->where(RouteId::constraints('id'))->name('notifications.read');
