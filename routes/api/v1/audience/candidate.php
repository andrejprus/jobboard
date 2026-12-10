<?php

use App\Enums\BusinessModule;

BusinessModule::Identity->mount('candidate');
BusinessModule::Candidates->mount('candidate');
BusinessModule::CandidateProfiles->mount('candidate');
BusinessModule::Settings->mount('candidate');
BusinessModule::Users->mount('candidate');
BusinessModule::Resumes->mount('candidate');
BusinessModule::Applications->mount('candidate');
BusinessModule::JobOffers->mount('candidate');
BusinessModule::Jobs->mount('candidate');
BusinessModule::CandidateMatching->mount('candidate');
BusinessModule::Favorites->mount('candidate');
BusinessModule::SavedSearches->mount('candidate');
BusinessModule::Companies->mount('candidate');
BusinessModule::Notifications->mount('candidate');
