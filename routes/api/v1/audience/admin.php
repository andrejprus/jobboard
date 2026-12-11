<?php

use App\Enums\BusinessModule;

BusinessModule::Administration->mount('admin');
BusinessModule::Media->mount('admin');
BusinessModule::Users->mount('admin');
BusinessModule::Avatars->mount('admin');
BusinessModule::Candidates->mount('admin');
BusinessModule::Companies->mount('admin');
BusinessModule::Verification->mount('admin');
BusinessModule::Jobs->mount('admin');
BusinessModule::Applications->mount('admin');
BusinessModule::Moderation->mount('admin');
BusinessModule::ContentManagement->mount('admin');
BusinessModule::Geography->mount('admin');
BusinessModule::JobCategories->mount('admin');
BusinessModule::Localization->mount('admin');
BusinessModule::TranslationManagement->mount('admin');
BusinessModule::SystemHealth->mount('admin');
BusinessModule::Security->mount('admin');
BusinessModule::Audit->mount('admin');
BusinessModule::Settings->mount('admin');
BusinessModule::Seo->mount('admin');
