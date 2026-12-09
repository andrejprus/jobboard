<?php

use App\Enums\BusinessModule;

BusinessModule::Jobs->mount('public');
BusinessModule::Companies->mount('public');
BusinessModule::JobCategories->mount('public');
BusinessModule::CandidateProfiles->mount('public');
BusinessModule::Localization->mount('public');
BusinessModule::ContentManagement->mount('public');
BusinessModule::Settings->mount('public');
