<?php

use App\Http\Controllers\Jobs\JobController;
use App\Http\Controllers\Jobs\JobDiscoveryController;
use App\Http\Controllers\Jobs\PublicHomeController;
use App\Http\Controllers\Jobs\RefreshVacancySourcesController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::get('jobs', [JobController::class, 'index'])->name('jobs.index');
Route::post('vacancy-sources/refresh', RefreshVacancySourcesController::class)->name('vacancy-sources.refresh');
Route::get('home', PublicHomeController::class)->name('home.show');

Route::get('jobs/{slug}/similar', [JobController::class, 'similar'])->name('jobs.similar');
Route::get('jobs/{slug}', [JobController::class, 'publicShow'])->name('jobs.show');

Route::get('job-discovery/{kind}', JobDiscoveryController::class)->name('job-discovery.index');
Route::get('job-discovery/{kind}/{entry}', JobDiscoveryController::class)
    ->where(RouteId::constraints('entry'))->name('job-discovery.show');
