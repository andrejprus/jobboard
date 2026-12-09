<?php

use App\Http\Controllers\Moderation\Admin\ModerationController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::middleware('can:admin.moderation')->group(function () {
    Route::get('/moderation', [ModerationController::class, 'index'])->name('moderation.index');
    Route::get('/moderation/{report}', [ModerationController::class, 'show'])->where(RouteId::constraints('report'))->name('moderation.show');
    Route::patch('/moderation/{report}', [ModerationController::class, 'update'])->where(RouteId::constraints('report'))->name('moderation.update');
    Route::post('/moderation/{report}/message', [ModerationController::class, 'reviewMessage'])
        ->where(RouteId::constraints('report'))->middleware('can:admin.messages.review')->name('moderation.message');
});
