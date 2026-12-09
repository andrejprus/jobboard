<?php

use App\Http\Controllers\CompanyTeams\Employer\TeamController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::get('/team/eligible', [TeamController::class, 'eligible'])->name('team.eligible');

Route::get('/team', [TeamController::class, 'index'])->name('team.index');

Route::post('/team', [TeamController::class, 'store'])->name('team.store');

Route::patch('/team/{member}', [TeamController::class, 'update'])->where(RouteId::constraints('member'))->name('team.update');
