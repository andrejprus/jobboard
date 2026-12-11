<?php

use App\Http\Controllers\CompanyTeams\Employer\TeamController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::get('/team/eligible', [TeamController::class, 'eligible'])->name('team.eligible');

Route::get('/team', [TeamController::class, 'index'])->name('team.index');

Route::post('/team', [TeamController::class, 'store'])->name('team.store');

Route::patch('/company/my-team-profile', [TeamController::class, 'updateOwnProfile'])->name('team.profile.update');

Route::patch('/team/{member}', [TeamController::class, 'update'])->where(RouteId::constraints('member'))->name('team.update');

Route::get('/team/departments', [TeamController::class, 'departments'])->name('team.departments');
Route::get('/team/invitations', [TeamController::class, 'invitations'])->name('team.invitations.index');
Route::post('/team/invitations/preview', [TeamController::class, 'preview'])->name('team.invitations.preview');
Route::post('/team/invitations/accept', [TeamController::class, 'accept'])->name('team.invitations.accept');
Route::delete('/team/invitations/{invitation}', [TeamController::class, 'revoke'])
    ->where(RouteId::constraints('invitation'))->name('team.invitations.revoke');
Route::get('/team/history', [TeamController::class, 'history'])->name('team.history');
Route::get('/team/{member}/assignments', [TeamController::class, 'assignments'])
    ->where(RouteId::constraints('member'))->name('team.assignments');
Route::post('/team/ownership', [TeamController::class, 'transfer'])->name('team.ownership');
