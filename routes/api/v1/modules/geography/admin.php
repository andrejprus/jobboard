<?php

use App\Http\Controllers\Geography\Admin\GeographyAdminController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::prefix('geography')->name('geography.')->middleware('can:admin.references')->group(function () {
    require __DIR__.'/api.php';
    Route::get('export', [GeographyAdminController::class, 'export'])
        ->middleware('throttle:4,1,admin-geography-export')->name('export');
    Route::post('{kind}', [GeographyAdminController::class, 'store'])
        ->whereIn('kind', ['countries', 'regions', 'cities'])->middleware('throttle:25,1,admin-geography-write')->name('store');
    Route::patch('{kind}/{entry}', [GeographyAdminController::class, 'update'])
        ->whereIn('kind', ['countries', 'regions', 'cities'])->where(RouteId::constraints('entry'))->middleware('throttle:25,1,admin-geography-write')->name('update');
});
