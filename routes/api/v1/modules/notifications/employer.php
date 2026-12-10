<?php

use App\Http\Controllers\Notifications\Employer\ActivityController;
use Illuminate\Support\Facades\Route;

Route::get('/notifications', [ActivityController::class, 'index'])->name('notifications');

Route::patch('/notifications/{notification}/read', [ActivityController::class, 'read'])->where('notification', '(application|event|task|notice)-[0-9]+')->name('notifications.read');
