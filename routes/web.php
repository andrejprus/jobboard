<?php

use Illuminate\Support\Facades\Route;

// The Vue SPA (resources/js) handles every page route; /api, /sanctum and /storage are served by Laravel.
Route::view('/{any?}', 'app')->where('any', '^(?!api|sanctum|storage|up).*$');
