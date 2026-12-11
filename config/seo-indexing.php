<?php

return [
    'capture' => (bool) env('SEO_INDEXING_CAPTURE', true),
    'enabled' => (bool) env('GOOGLE_INDEXING_ENABLED', false),
    'site_url' => env('SEO_INDEXING_SITE_URL', env('APP_URL')),
    'credentials_file' => env('GOOGLE_INDEXING_CREDENTIALS_FILE'),
    'daily_limit' => (int) env('GOOGLE_INDEXING_DAILY_LIMIT', 200),
    'minute_limit' => (int) env('GOOGLE_INDEXING_MINUTE_LIMIT', 380),
    'max_attempts' => 6,
    'search_console_property' => env('GOOGLE_SEARCH_CONSOLE_PROPERTY'),
    'search_console_credentials_file' => env('GOOGLE_SEARCH_CONSOLE_CREDENTIALS_FILE'),
    'bing_site_url' => env('BING_WEBMASTER_SITE_URL'),
    'bing_key_file' => env('BING_WEBMASTER_API_KEY_FILE'),
];
