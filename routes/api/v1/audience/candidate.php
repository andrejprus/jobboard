<?php

use App\Http\Controllers\Api\V1\Candidate\AccountDataController;
use App\Http\Controllers\Api\V1\Candidate\ApplicationController;
use App\Http\Controllers\Api\V1\Candidate\OfferController;
use App\Http\Controllers\Api\V1\Candidate\DashboardController;
use App\Http\Controllers\Api\V1\Candidate\DiscoveryController;
use App\Http\Controllers\Api\V1\Candidate\NotificationController;
use App\Http\Controllers\Api\V1\Candidate\ProfileAssetController;
use App\Http\Controllers\Api\V1\Candidate\ProfileController;
use App\Http\Controllers\Api\V1\Candidate\ProfileEntryController;
use App\Http\Controllers\Api\V1\Candidate\ResumeController;
use App\Http\Controllers\Api\V1\Candidate\ResumeGrantController;
use App\Http\Controllers\Api\V1\Candidate\SettingsController;
use Illuminate\Support\Facades\Route;

Route::get('/dashboard', DashboardController::class)->name('dashboard');

Route::middleware('can:profile.own')->group(function () {
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/avatar', [ProfileAssetController::class, 'storeAvatar'])->name('profile.avatar.store');
    Route::get('/profile/avatar', [ProfileAssetController::class, 'avatar'])->name('profile.avatar.show');
    Route::delete('/profile/avatar', [ProfileAssetController::class, 'removeAvatar'])->name('profile.avatar.delete');
    Route::put('/profile/experience/order', [ProfileEntryController::class, 'orderWork'])->name('profile.experience.order');
    Route::get('/profile/entries/{id}/assets/{asset}', [ProfileAssetController::class, 'portfolio'])
        ->whereNumber('id')->whereUuid('asset')->name('profile.entries.assets');
    Route::get('/profile/entries', [ProfileEntryController::class, 'index'])->name('profile.entries.index');
    Route::post('/profile/entries', [ProfileEntryController::class, 'store'])->name('profile.entries.store');
    Route::patch('/profile/entries/{id}', [ProfileEntryController::class, 'update'])->whereNumber('id')->name('profile.entries.update');
    Route::delete('/profile/entries/{id}', [ProfileEntryController::class, 'destroy'])->whereNumber('id')->name('profile.entries.delete');
    Route::get('/profile/entries/{id}/document', [ProfileEntryController::class, 'document'])->whereNumber('id')->name('profile.entries.document');
});

Route::middleware('can:settings.own')->group(function () {
    Route::get('/settings', [SettingsController::class, 'show'])->name('settings.show');
    Route::patch('/settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::get('/privacy', [SettingsController::class, 'privacy'])->name('privacy.show');
    Route::patch('/privacy', [SettingsController::class, 'updatePrivacy'])->name('privacy.update');
    Route::get('/privacy/requests', [AccountDataController::class, 'requests'])->name('privacy.requests.index');
    Route::post('/privacy/requests', [AccountDataController::class, 'create'])->name('privacy.requests.store');
    Route::get('/privacy/requests/{id}/export', [AccountDataController::class, 'export'])->whereNumber('id')->name('privacy.requests.export');
});

Route::middleware('can:resumes.own')->group(function () {
    Route::get('/resumes', [ResumeController::class, 'index'])->name('resumes.index');
    Route::post('/resumes', [ResumeController::class, 'store'])->name('resumes.store');
    Route::patch('/resumes/{id}', [ResumeController::class, 'update'])->whereNumber('id')->name('resumes.update');
    Route::post('/resumes/{id}/grants', [ResumeGrantController::class, 'store'])->whereNumber('id')->name('resumes.grants.store');
    Route::delete('/resumes/{id}/grants/{grant}', [ResumeGrantController::class, 'destroy'])
        ->whereNumber(['id', 'grant'])->name('resumes.grants.delete');
    Route::post('/resumes/{id}/copy', [ResumeController::class, 'duplicate'])->whereNumber('id')->name('resumes.copy');
    Route::delete('/resumes/{id}', [ResumeController::class, 'destroy'])->whereNumber('id')->name('resumes.delete');
    Route::post('/resumes/{id}/versions', [ResumeController::class, 'version'])->whereNumber('id')->name('resumes.versions.store');
    Route::get('/resumes/{id}/versions/{version}', [ResumeController::class, 'download'])
        ->whereNumber(['id', 'version'])->name('resumes.versions.download');
});

Route::middleware('can:applications.own')->group(function () {
    Route::get('/applications', [ApplicationController::class, 'index'])->name('applications.index');
    Route::patch('/applications/{id}/withdraw', [ApplicationController::class, 'withdraw'])->whereNumber('id')->name('applications.withdraw');
    Route::get('/applications/{application}/offers', [OfferController::class, 'index'])
        ->whereNumber('application')->name('applications.offers.index');
    Route::post('/applications/{application}/offers/{offer}/response', [OfferController::class, 'respond'])
        ->whereNumber(['application', 'offer'])->name('applications.offers.respond');
});

Route::get('/jobs', [DiscoveryController::class, 'jobs'])->name('jobs');
Route::get('/recommendations', [DiscoveryController::class, 'recommendations'])->name('recommendations.index');
Route::get('/favorites', [DiscoveryController::class, 'favorites'])->name('favorites.index');
Route::put('/favorites/{id}', [DiscoveryController::class, 'saveFavorite'])->whereNumber('id')->name('favorites.store');
Route::delete('/favorites/{id}', [DiscoveryController::class, 'removeFavorite'])->whereNumber('id')->name('favorites.delete');
Route::get('/saved-searches', [DiscoveryController::class, 'searches'])->name('saved-searches.index');
Route::post('/saved-searches', [DiscoveryController::class, 'saveSearch'])->name('saved-searches.store');
Route::delete('/saved-searches/{id}', [DiscoveryController::class, 'removeSearch'])->whereNumber('id')->name('saved-searches.delete');
Route::get('/companies', [DiscoveryController::class, 'companies'])->name('companies.index');
Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
Route::patch('/notifications/{id}/read', [NotificationController::class, 'read'])->whereNumber('id')->name('notifications.read');
