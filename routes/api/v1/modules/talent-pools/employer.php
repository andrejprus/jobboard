<?php

use App\Http\Controllers\TalentPools\Employer\TalentPoolController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::get('/talent-pool', [TalentPoolController::class, 'lists'])->name('talent-pool.index');

Route::post('/talent-pool', [TalentPoolController::class, 'createList'])->name('talent-pool.store');

Route::get('/talent-pool/{list}', [TalentPoolController::class, 'entries'])->where(RouteId::constraints('list'))->name('talent-pool.entries');

Route::put('/talent-pool/{list}/applications/{application}', [TalentPoolController::class, 'saveEntry'])
    ->where(RouteId::constraints('list', 'application'))->name('talent-pool.entries.save');

Route::delete('/talent-pool/{list}/applications/{application}', [TalentPoolController::class, 'removeEntry'])
    ->where(RouteId::constraints('list', 'application'))->name('talent-pool.entries.delete');
