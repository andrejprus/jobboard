<?php

use App\Http\Controllers\Media\Admin\PublicImageLibraryController;
use Illuminate\Support\Facades\Route;

Route::prefix('avatar-media')->name('avatar-media.')->middleware('can:admin.avatar-media')->group(function () {
    Route::get('/images', [PublicImageLibraryController::class, 'index'])->name('images.index');
    Route::post('/images', [PublicImageLibraryController::class, 'store'])->name('images.store');
    Route::patch('/images/{asset}', [PublicImageLibraryController::class, 'update'])->whereNumber('asset')->name('images.update');
    Route::put('/images/{asset}/placement', [PublicImageLibraryController::class, 'assign'])->whereNumber('asset')->name('images.assign');
    Route::delete('/images/{asset}', [PublicImageLibraryController::class, 'destroy'])->whereNumber('asset')->name('images.destroy');
});
