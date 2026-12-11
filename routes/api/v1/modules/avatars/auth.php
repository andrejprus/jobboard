<?php

use App\Http\Controllers\Avatars\AvatarController;
use App\Http\Middleware\Identity\EnsureAccountIsActive;
use App\Http\Middleware\Identity\RequireApiAbility;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', EnsureAccountIsActive::class, RequireApiAbility::class])->group(function (): void {
    Route::get('avatar', [AvatarController::class, 'self'])->name('avatar');
    Route::get('avatars/{user}', [AvatarController::class, 'show'])->where(RouteId::constraints('user'))->name('avatars.show');
});
