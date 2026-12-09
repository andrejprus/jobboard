<?php

use App\Http\Controllers\CandidateProfiles\Candidate\WorkPreferencesController;
use Illuminate\Support\Facades\Route;

Route::middleware('can:profile.own')->group(function () {
    Route::get('/preferences', [WorkPreferencesController::class, 'show'])->name('preferences.show');
    Route::patch('/preferences', [WorkPreferencesController::class, 'update'])->name('preferences.update');
});
