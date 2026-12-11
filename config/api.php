<?php

return [
    'rate_limits' => [
        'anonymous_per_minute' => (int) env('API_V1_ANONYMOUS_PER_MINUTE', 120),
        'authenticated_per_minute' => (int) env('API_V1_AUTHENTICATED_PER_MINUTE', 240),
        'public_media_per_minute' => (int) env('API_PUBLIC_MEDIA_PER_MINUTE', 600),
    ],
];
