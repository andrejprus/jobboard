<?php

use App\Http\Controllers\Identity\OnboardingController;
use Illuminate\Support\Facades\Route;

Route::middleware('can:profile.own')->group(function (): void {
    Route::get('/onboarding', [OnboardingController::class, 'candidate'])->name('onboarding.show');
    Route::patch('/onboarding', [OnboardingController::class, 'updateCandidate'])->name('onboarding.update');
});
