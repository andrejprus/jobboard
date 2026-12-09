<?php

use App\Http\Controllers\ContentManagement\Admin\ContentController;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Support\Facades\Route;

Route::middleware('can:admin.moderation')->group(function () {
    Route::get('/content', [ContentController::class, 'index'])->name('content.index');
    Route::put('/content/{slug}/{locale}', [ContentController::class, 'update'])->where(['slug' => '[a-z0-9][a-z0-9-]{0,79}', 'locale' => ManagedLanguage::CODE])->name('content.update');
});
