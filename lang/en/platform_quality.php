<?php

return [
    'title' => 'Platform quality',
    'description' => 'Check installed system data and review saved quality checks.',
    'datasets' => 'System datasets',
    'dataset_scope' => 'These counts compare expected records with the installed data.',
    'observed_at' => 'Last checked',
    'refresh' => 'Refresh data',
    'dataset_count' => '{present} of {expected} records installed',
    'open_dataset' => 'Open {dataset}',
    'version' => 'Dataset version',
    'missing' => 'Missing records ({count})',
    'limited' => 'Showing the first {count} missing keys.',
    'icons' => 'Icon registry',
    'report' => 'Latest quality report',
    'report_scope' => 'This report describes a separate set of checks from a specific revision.',
    'no_report' => 'No saved quality report is available.',
    'checked_at' => 'Checks completed',
    'revision' => 'Code revision',
    'environment' => 'Environment',
    'worktree_dirty' => 'This run included uncommitted changes.',
    'environments' => [
        'local' => 'Local verification',
        'ci' => 'Continuous integration',
    ],
    'gates' => [
        'passed' => 'Passed',
        'failed' => 'Failed',
        'blocked' => 'Blocked',
        'skipped' => 'Skipped',
        'not_applicable' => 'Not applicable',
    ],
];
