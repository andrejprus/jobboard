<?php

use App\Http\Controllers\ContentManagement\Admin\ContentController;
use App\Http\Controllers\ContentManagement\PublicSite\ContactMessageController;
use Illuminate\Support\Facades\Route;

Route::get('content/{slug}', [ContentController::class, 'publicShow'])->name('content.show');

Route::post('contact', [ContactMessageController::class, 'store'])->middleware('throttle:5,60')->name('contact.store');
