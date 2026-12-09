<?php

use App\Http\Controllers\Settings\PlatformPublicSettingsController;
use Illuminate\Support\Facades\Route;

Route::get('settings', PlatformPublicSettingsController::class)->name('settings');
