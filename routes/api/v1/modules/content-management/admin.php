<?php

use App\Enums\TranslationManagement\TranslationTransition;
use App\Http\Controllers\ContentManagement\Admin\ContactMessageController;
use App\Http\Controllers\ContentManagement\Admin\ContentController;
use App\Http\Controllers\ContentManagement\Admin\ContentRevisionController;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Support\Facades\Route;

Route::middleware('can:admin.moderation')->group(function () {
    Route::get('/contact-messages', [ContactMessageController::class, 'index'])->name('contact-messages.index');
    Route::patch('/contact-messages/{contactMessage}/resolve', [ContactMessageController::class, 'resolve'])
        ->whereNumber('contactMessage')->name('contact-messages.resolve');

    Route::patch('/contact-messages/{contactMessage}/reopen', [ContactMessageController::class, 'reopen'])
        ->whereNumber('contactMessage')->name('contact-messages.reopen');
    Route::get('/content', [ContentController::class, 'index'])->name('content.index');
    Route::put('/content/{slug}/{locale}', [ContentController::class, 'update'])->where(['slug' => '[a-z0-9][a-z0-9-]{0,79}', 'locale' => ManagedLanguage::CODE])->name('content.update');
    Route::prefix('/content/{slug}/{locale}')->where(['slug' => '[a-z0-9][a-z0-9-]{0,79}', 'locale' => ManagedLanguage::CODE])->name('content.')->group(function () {
        Route::get('/revisions', [ContentRevisionController::class, 'index'])->name('revisions');
        Route::put('/draft', [ContentRevisionController::class, 'draft'])->name('draft');
        Route::post('/revisions/{transition}', [ContentRevisionController::class, 'transition'])
            ->whereIn('transition', array_column(array_filter(TranslationTransition::cases(), fn (TranslationTransition $transition): bool => $transition !== TranslationTransition::Reset), 'value'))
            ->name('transition');
    });
});
