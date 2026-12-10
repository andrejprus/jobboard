<?php

use App\Services\Localization\PublishedTranslationLoader;
use App\Services\Localization\PublishedTranslationManager;

return [
    'translation_loaders' => [PublishedTranslationLoader::class],
    'translation_manager' => PublishedTranslationManager::class,
];
