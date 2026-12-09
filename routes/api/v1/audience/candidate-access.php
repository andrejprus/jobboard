<?php

use App\Enums\BusinessModule;

BusinessModule::Moderation->mount('candidate-access');
BusinessModule::Applications->mount('candidate-access');
