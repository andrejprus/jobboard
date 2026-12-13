<?php

declare(strict_types=1);

use Illuminate\Database\Connection as BridgeConnection;

/** Confirm that each migrated partial unique index still includes its generated marker. */
function mysqlBridgeCheckIndexes(BridgeConnection $database): int
{
    $schema = $database->getSchemaBuilder();
    $rules = [
        'candidate_privacy_requests' => ['one_pending_privacy_request', ['user_id', 'kind']],
        'managed_languages' => ['one_default_language', ['is_default']],
        'candidate_resumes' => ['candidate_resumes_primary', ['user_id']],
        'job_form_drafts' => ['one_active_job_edit_draft', ['company_id', 'created_by', 'job_id']],
        'recruitment_offers' => ['recruitment_offers_current', ['application_id']],
    ];
    foreach ($rules as $name => [$label, $columns]) {
        $guard = collect($schema->getColumns($name))->firstWhere('name', 'jb_unique_guard');
        $index = collect($schema->getIndexes($name))->firstWhere('name', $label);
        if (empty($guard['generation']) || ! $guard['nullable'] || empty($index['unique'])
            || $index['columns'] !== [...$columns, 'jb_unique_guard']) {
            throw new RuntimeException('Conditional uniqueness check failed for '.$name);
        }
    }

    return count($rules);
}
