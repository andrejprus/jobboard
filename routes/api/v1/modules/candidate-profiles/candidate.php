<?php

use App\Http\Controllers\CandidateProfiles\Candidate\ProfileAssetController;
use App\Http\Controllers\CandidateProfiles\Candidate\ProfileController;
use App\Http\Controllers\CandidateProfiles\Candidate\ProfileEntryController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::middleware('can:profile.own')->group(function () {
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/avatar', [ProfileAssetController::class, 'storeAvatar'])->name('profile.avatar.store');
    Route::get('/profile/avatar', [ProfileAssetController::class, 'avatar'])->name('profile.avatar.show');
    Route::delete('/profile/avatar', [ProfileAssetController::class, 'removeAvatar'])->name('profile.avatar.delete');
    Route::post('/profile/cover', [ProfileAssetController::class, 'storeCover'])->name('profile.cover.store');
    Route::get('/profile/cover', [ProfileAssetController::class, 'cover'])->name('profile.cover.show');
    Route::delete('/profile/cover', [ProfileAssetController::class, 'removeCover'])->name('profile.cover.delete');
    Route::put('/profile/experience/order', [ProfileEntryController::class, 'orderWork'])->name('profile.experience.order');
    Route::get('/profile/entries/{id}/assets/{asset}', [ProfileAssetController::class, 'portfolio'])
        ->where(RouteId::constraints('id'))->whereUuid('asset')->name('profile.entries.assets');
    Route::get('/profile/entries', [ProfileEntryController::class, 'index'])->name('profile.entries.index');
    Route::post('/profile/entries', [ProfileEntryController::class, 'store'])->name('profile.entries.store');
    Route::patch('/profile/entries/{id}', [ProfileEntryController::class, 'update'])->where(RouteId::constraints('id'))->name('profile.entries.update');
    Route::delete('/profile/entries/{id}', [ProfileEntryController::class, 'destroy'])->where(RouteId::constraints('id'))->name('profile.entries.delete');
    Route::get('/profile/entries/{id}/document', [ProfileEntryController::class, 'document'])->where(RouteId::constraints('id'))->name('profile.entries.document');
});
