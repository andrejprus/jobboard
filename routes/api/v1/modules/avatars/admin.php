<?php

use App\Http\Controllers\Avatars\Admin\AvatarMediaController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::prefix('avatar-media')->name('avatar-media.')->middleware('can:admin.avatar-media')->group(function () {
    Route::get('/', [AvatarMediaController::class, 'index'])->name('index');
    Route::post('/', [AvatarMediaController::class, 'store'])->name('store');
    Route::delete('/assets/{asset}', [AvatarMediaController::class, 'destroy'])->where(RouteId::constraints('asset'))->name('destroy');
    Route::get('/assets/{asset}/preview', [AvatarMediaController::class, 'preview'])->where(RouteId::constraints('asset'))->name('preview');
    Route::get('/assignments', [AvatarMediaController::class, 'assignments'])->name('assignments');
    Route::put('/assignments/{user}', [AvatarMediaController::class, 'assign'])->where(RouteId::constraints('user'))->name('assign');
    Route::get('/audit', [AvatarMediaController::class, 'audit'])->name('audit');
    Route::post('/sync', [AvatarMediaController::class, 'sync'])->name('sync');
    Route::get('/report', [AvatarMediaController::class, 'report'])->name('report');
});
