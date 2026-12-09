<?php

use App\Http\Controllers\JobCategories\Admin\ReferenceController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::middleware('can:admin.references')->group(function () {
    Route::get('/references', [ReferenceController::class, 'kinds'])->name('references.kinds');
    Route::get('/references/{kind}', [ReferenceController::class, 'index'])->name('references.index');
    Route::post('/references/{kind}', [ReferenceController::class, 'store'])->name('references.store');
    Route::patch('/references/{kind}/{entry}', [ReferenceController::class, 'update'])->where(RouteId::constraints('entry'))->name('references.update');
});
