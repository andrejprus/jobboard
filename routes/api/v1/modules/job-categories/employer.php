<?php

use App\Http\Controllers\JobCategories\ProfessionSuggestionController;
use Illuminate\Support\Facades\Route;

Route::post('profession-suggestions', [ProfessionSuggestionController::class, 'store'])
    ->middleware('can:jobs.manage')->name('profession-suggestions.store');
