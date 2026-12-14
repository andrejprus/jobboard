<?php

use App\Http\Controllers\Candidates\CandidateController;
use App\Http\Controllers\Candidates\CandidateWorkspaceController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::middleware('can:candidates.search')->group(function () {
    Route::get('/candidate-search', [CandidateController::class, 'index'])->name('candidate-search');
    Route::get('/candidates/{candidate}', [CandidateController::class, 'show'])->where(RouteId::constraints('candidate'))->name('candidates.show');
    Route::get('/candidates/{candidate}/invitation-jobs', [CandidateController::class, 'invitationJobs'])->where(RouteId::constraints('candidate'))->name('candidates.invitation-jobs');
    Route::post('/candidates/{candidate}/invite', [CandidateController::class, 'invite'])->where(RouteId::constraints('candidate'))->name('candidates.invite');
    Route::get('/favorite-candidates', [CandidateWorkspaceController::class, 'favorites'])->name('favorite-candidates.index');
    Route::put('/favorite-candidates/{candidate}', [CandidateWorkspaceController::class, 'saveCandidate'])->where(RouteId::constraints('candidate'))->name('favorite-candidates.store');
    Route::delete('/favorite-candidates/{candidate}', [CandidateWorkspaceController::class, 'removeCandidate'])->where(RouteId::constraints('candidate'))->name('favorite-candidates.destroy');
    Route::get('/saved-searches', [CandidateWorkspaceController::class, 'searches'])->name('saved-searches.index');
    Route::post('/saved-searches', [CandidateWorkspaceController::class, 'saveSearch'])->name('saved-searches.store');
    Route::put('/saved-searches/{search}/link-alert', [CandidateWorkspaceController::class, 'linkAlert'])->where(RouteId::constraints('search'))->name('saved-searches.link-alert');
    Route::get('/saved-searches/{search}', [CandidateWorkspaceController::class, 'search'])->where(RouteId::constraints('search'))->name('saved-searches.show');
    Route::patch('/saved-searches/{search}', [CandidateWorkspaceController::class, 'renameSearch'])->where(RouteId::constraints('search'))->name('saved-searches.rename');
    Route::delete('/saved-searches/{search}', [CandidateWorkspaceController::class, 'removeSearch'])->where(RouteId::constraints('search'))->name('saved-searches.destroy');
    Route::get('/candidate-lists', [CandidateWorkspaceController::class, 'lists'])->name('candidate-lists.index');
    Route::post('/candidate-lists', [CandidateWorkspaceController::class, 'createList'])->name('candidate-lists.store');
    Route::get('/candidate-lists/{list}', [CandidateWorkspaceController::class, 'showList'])->where(RouteId::constraints('list'))->name('candidate-lists.show');
    Route::delete('/candidate-lists/{list}', [CandidateWorkspaceController::class, 'removeList'])->where(RouteId::constraints('list'))->name('candidate-lists.destroy');
    Route::put('/candidate-lists/{list}/candidates', [CandidateWorkspaceController::class, 'addListMembers'])->where(RouteId::constraints('list'))->name('candidate-lists.members.store');
    Route::delete('/candidate-lists/{list}/candidates/{candidate}', [CandidateWorkspaceController::class, 'removeListMember'])
        ->where(RouteId::constraints('list', 'candidate'))->name('candidate-lists.members.destroy');
});
