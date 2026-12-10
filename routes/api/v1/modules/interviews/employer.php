<?php

use App\Http\Controllers\Interviews\Employer\InterviewController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::middleware('can:applications.inbox')->group(function () {
    Route::get('/interviews', [InterviewController::class, 'index'])->name('interviews.index');
    Route::get('/interviews/calendar', [InterviewController::class, 'calendar'])->name('interviews.calendar');
    Route::post('/interviews', [InterviewController::class, 'store'])->name('interviews.store');
    Route::get('/interviews/{interview}/history', [InterviewController::class, 'history'])->where(RouteId::constraints('interview'))->name('interviews.history');
    Route::patch('/interviews/{interview}', [InterviewController::class, 'update'])->where(RouteId::constraints('interview'))->name('interviews.update');
});
