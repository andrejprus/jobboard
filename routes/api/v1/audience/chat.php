<?php

use App\Http\Controllers\Api\ChatController;
use Illuminate\Support\Facades\Route;

Route::get('messages/{conversation}/history', [ChatController::class, 'history'])->whereNumber('conversation')->name('messages.history');
Route::put('messages/{conversation}/block', [ChatController::class, 'block'])->whereNumber('conversation')->name('messages.block');
Route::get('messages/{conversation}/attachments/{attachment}', [ChatController::class, 'download'])
    ->whereNumber(['conversation', 'attachment'])->name('messages.attachments.download');
Route::post('messages/{conversation}/reports', [ChatController::class, 'report'])
    ->whereNumber('conversation')->middleware('throttle:10,1')->name('messages.reports.store');
