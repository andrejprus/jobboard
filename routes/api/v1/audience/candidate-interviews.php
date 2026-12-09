<?php

use App\Http\Controllers\Api\V1\Employer\InterviewController;
use Illuminate\Support\Facades\Route;

Route::get('/interviews', [InterviewController::class, 'candidateIndex'])->name('interviews.index');
Route::patch('/interviews/{interview}', [InterviewController::class, 'candidateRespond'])->whereNumber('interview')->name('interviews.respond');
