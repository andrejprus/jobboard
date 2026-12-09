<?php

use App\Http\Controllers\Messaging\ChatController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

foreach (['candidate', 'employer'] as $audience) {
    Route::prefix("v1/{$audience}")->name("audience.{$audience}.")->middleware(["role:{$audience}", 'can:messages.own'])
        ->group(function () use ($audience) {
            Route::get('messages', [ChatController::class, 'index'])->name('messages.index');
            Route::get('messages/{conversation}', [ChatController::class, 'show'])->where(RouteId::constraints('conversation'))->name('messages.show');
            Route::post('messages/{conversation}', [ChatController::class, 'sendMessage'])->where(RouteId::constraints('conversation'))->name('messages.send');
            require __DIR__.'/actions.php';
            if ($audience === 'employer') {
                Route::post('messages', [ChatController::class, 'store'])->name('messages.start');
            }
        });
}
