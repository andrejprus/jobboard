<?php

use Laravel\Boost\Mcp\Tools\BrowserLogs;
use Laravel\Boost\Mcp\Tools\DatabaseQuery;
use Laravel\Boost\Mcp\Tools\RecordRule;

return [
    'enabled' => env('APP_ENV', 'production') === 'local' && (bool) env('BOOST_ENABLED', true),
    'browser_logs_watcher' => false,
    'tinker_tool_enabled' => (bool) env('BOOST_TINKER_TOOL_ENABLED', false),
    'rules' => ['enabled' => false],
    'mcp' => [
        'tools' => [
            'exclude' => [BrowserLogs::class, DatabaseQuery::class, RecordRule::class],
        ],
    ],
];
