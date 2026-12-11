<?php

use App\Http\Controllers\Messaging\ChatController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::get('messages/{conversation}/history', [ChatController::class, 'history'])->where(RouteId::constraints('conversation'))->name('messages.history');
Route::put('messages/{conversation}/block', [ChatController::class, 'block'])->where(RouteId::constraints('conversation'))->name('messages.block');
// A participant can open a private file directly in a new browser tab, without an Origin or Referer.
Route::withoutMiddleware(EnsureFrontendRequestsAreStateful::class)->middleware('web')->group(function (): void {
    Route::get('messages/{conversation}/attachments/{attachment}', [ChatController::class, 'download'])
        ->where(RouteId::constraints('conversation', 'attachment'))->name('messages.attachments.download');
    Route::get('messages/{conversation}/attachments/{attachment}/preview', [ChatController::class, 'previewAttachment'])
        ->where(RouteId::constraints('conversation', 'attachment'))->name('messages.attachments.preview');
});
Route::post('messages/{conversation}/reports', [ChatController::class, 'report'])
    ->where(RouteId::constraints('conversation'))->middleware('throttle:10,1')->name('messages.reports.store');
