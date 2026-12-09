<?php

use Illuminate\Support\Facades\Route;

// The Vue SPA (resources/js) handles every page route. Only the `api`, `sanctum` and `storage`
// path segments (and the exact `/up` health check) are left to Laravel, so pages such as
// `/updates`, `/apiary` or `/storagex` still reach the SPA.
Route::view('/{any?}', 'app')->where('any', '^(?!(?:api|sanctum|storage)(?:/|$)|up$).*$');
