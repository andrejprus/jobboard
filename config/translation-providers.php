<?php

return [
    'chunk_size' => 10,
    'max_chunk_characters' => 8000,
    'max_task_characters' => 30000,
    'deepl' => [
        'key' => env('DEEPL_AUTH_KEY'),
    ],
];
