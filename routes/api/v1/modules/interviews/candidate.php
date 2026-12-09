<?php

use App\Http\Controllers\Interviews\Employer\InterviewController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::get('/interviews', [InterviewController::class, 'candidateIndex'])->name('interviews.index');
Route::patch('/interviews/{interview}', [InterviewController::class, 'candidateRespond'])->where(RouteId::constraints('interview'))->name('interviews.respond');
