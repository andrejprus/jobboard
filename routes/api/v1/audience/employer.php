<?php

use App\Enums\BusinessModule;

BusinessModule::Identity->mount('employer');
BusinessModule::Companies->mount('employer');
BusinessModule::Recruitment->mount('employer');
BusinessModule::Settings->mount('employer');
BusinessModule::Verification->mount('employer');
BusinessModule::CompanyTeams->mount('employer');
BusinessModule::Jobs->mount('employer');
BusinessModule::JobCategories->mount('employer');
BusinessModule::Candidates->mount('employer');
BusinessModule::CandidateMatching->mount('employer');
BusinessModule::Applications->mount('employer');
BusinessModule::AtsPipeline->mount('employer');
BusinessModule::JobOffers->mount('employer');
BusinessModule::Interviews->mount('employer');
BusinessModule::Analytics->mount('employer');
BusinessModule::Reports->mount('employer');
BusinessModule::Notifications->mount('employer');
BusinessModule::Tasks->mount('employer');
BusinessModule::TalentPools->mount('employer');
