<?php

use App\Enums\BusinessModule;

BusinessModule::Moderation->mount('employer-access');
BusinessModule::Applications->mount('employer-access');
BusinessModule::Resumes->mount('employer-access');
BusinessModule::CandidateProfiles->mount('employer-access');
