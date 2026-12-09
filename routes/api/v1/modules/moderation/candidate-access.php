<?php

use App\Http\Controllers\Moderation\Admin\ModerationController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/candidate')->middleware('role:candidate')->group(function () {
    Route::post('reports', [ModerationController::class, 'file'])->middleware('throttle:10,1')->name('audience.candidate.reports');
});
