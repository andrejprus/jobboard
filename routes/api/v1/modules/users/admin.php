<?php

use App\Http\Controllers\Users\Admin\UserController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::get('/users', [UserController::class, 'index'])->middleware('can:admin.users')->name('users.index');

Route::post('/users/export', [UserController::class, 'export'])->middleware('can:admin.users.export')->name('users.export');

Route::get('/users/{user}', [UserController::class, 'show'])->where(RouteId::constraints('user'))->middleware('can:admin.users')->name('users.show');

Route::patch('/users/{user}', [UserController::class, 'update'])->where(RouteId::constraints('user'))->middleware('can:admin.users')->name('users.update');

Route::patch('/privacy-requests/{privacyRequest}', [UserController::class, 'resolvePrivacy'])
    ->where(RouteId::constraints('privacyRequest'))->middleware('can:admin.users.export')->name('privacy-requests.update');

Route::post('/privacy-requests/{privacyRequest}/execute', [UserController::class, 'executeDeletion'])
    ->where(RouteId::constraints('privacyRequest'))->middleware('can:admin.users.delete')->name('privacy-requests.execute');
