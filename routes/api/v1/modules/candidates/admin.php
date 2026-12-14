<?php

use App\Http\Controllers\Candidates\Admin\CandidateController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::middleware('can:admin.candidates')->group(function () {
    Route::get('/candidates', [CandidateController::class, 'index'])->name('candidates.index');
    Route::get('/candidates/{candidate}', [CandidateController::class, 'show'])->where(RouteId::constraints('candidate'))->name('candidates.show');
    Route::get('/candidates/{candidate}/avatar', [CandidateController::class, 'avatar'])->where(RouteId::constraints('candidate'))->name('candidates.avatar');
    Route::patch('/candidates/{candidate}', [CandidateController::class, 'update'])->where(RouteId::constraints('candidate'))->name('candidates.update');
});

Route::post('/candidates/{candidate}/contacts', [CandidateController::class, 'contacts'])
    ->where(RouteId::constraints('candidate'))->middleware('can:admin.pii')->name('candidates.contacts');
