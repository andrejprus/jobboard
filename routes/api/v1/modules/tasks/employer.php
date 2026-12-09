<?php

use App\Http\Controllers\Tasks\Employer\TaskController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::get('/tasks', [TaskController::class, 'index'])->name('tasks.index');

Route::post('/tasks', [TaskController::class, 'store'])->name('tasks.store');

Route::patch('/tasks/{task}', [TaskController::class, 'update'])->where(RouteId::constraints('task'))->name('tasks.update');
