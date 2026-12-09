<?php

use App\Http\Controllers\ContentManagement\Admin\ContentController;
use Illuminate\Support\Facades\Route;

Route::get('content/{slug}', [ContentController::class, 'publicShow'])->name('content.show');
