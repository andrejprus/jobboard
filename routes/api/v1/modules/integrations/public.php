<?php

use App\Http\Controllers\Integrations\OpenApiController;
use Illuminate\Support\Facades\Route;

Route::get('openapi.json', OpenApiController::class)->name('openapi');
