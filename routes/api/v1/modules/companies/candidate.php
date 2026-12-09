<?php

use App\Http\Controllers\Candidates\Candidate\DiscoveryController;
use Illuminate\Support\Facades\Route;

Route::get('/companies', [DiscoveryController::class, 'companies'])->name('companies.index');
