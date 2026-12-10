<?php

use Illuminate\Support\Facades\Route;

Route::middleware('throttle:api-v1')->group(base_path('routes/api/v1.php'));

require base_path('routes/api/legacy.php');
