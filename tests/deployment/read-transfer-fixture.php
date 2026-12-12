<?php

use App\Models\Companies\Company;
use App\Models\Companies\CompanyOffice;
use App\Models\SystemHealth\SqliteForeignKeyViolation;
use App\Models\SystemHealth\SqliteIntegrityCheck;

// Executed only by the standalone HTTP transfer test, after its isolated bootstrap.
$fixture = realpath(dirname(getcwd()).'/database.sqlite');
if ($fixture === false || $fixture !== realpath(config('database.connections.sqlite.database'))) {
    throw new RuntimeException('Unexpected transfer fixture connection.');
}

$company = Company::query()->with([
    'offices', 'departments', 'documents', 'publicProfile',
    'jobs' => static fn ($jobs) => $jobs->where('slug', 'local-job'),
])->where('slug', 'local-company')->first();

echo json_encode([
    'server_offices' => CompanyOffice::query()->where('name', 'Server office')->get(['id', 'name']),
    'company' => $company?->getKey(),
    'offices' => $company?->offices->pluck('id', 'name'),
    'departments' => $company?->departments->mapWithKeys(static fn ($department) => [
        $department->name => [$department->getKey(), $department->parent_id, $department->location_id],
    ]),
    'job_offices' => $company?->jobs->pluck('company_office_id'),
    'metadata' => $company?->publicProfile?->media_metadata,
    'documents' => $company?->documents->pluck('path'),
    'foreign_key_violations' => SqliteForeignKeyViolation::query()->count(),
    'integrity' => SqliteIntegrityCheck::passes(),
], JSON_THROW_ON_ERROR);
