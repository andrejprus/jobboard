<?php

use App\Http\Controllers\Identity\OnboardingController;
use Illuminate\Support\Facades\Route;

Route::get('/onboarding', [OnboardingController::class, 'employer'])->name('onboarding.show');
Route::patch('/onboarding', [OnboardingController::class, 'updateEmployer'])->name('onboarding.update');
