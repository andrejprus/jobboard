<?php

use App\Enums\BusinessModule;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

BusinessModule::Jobs->mount('public');
BusinessModule::Media->mount('public');
BusinessModule::Companies->mount('public');
BusinessModule::JobCategories->mount('public');
BusinessModule::CandidateProfiles->mount('public');
BusinessModule::Localization->mount('public');
BusinessModule::ContentManagement->mount('public');
BusinessModule::Settings->mount('public');
BusinessModule::Integrations->mount('public');

Route::name('geography.')->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)
    ->group(fn () => BusinessModule::Geography->mount('api'));
