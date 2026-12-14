<?php

declare(strict_types=1);

use App\Queries\Administration\DashboardOverview;
use App\Services\Identity\SignInOptions;
use App\Support\Identity\AccountEmail;
use Illuminate\Database\Connection;

/** Existing sign-ins have their own immutable keys on each installation. */
function publicationAccounts(string $address): array
{
    $paired = [];
    foreach (app(SignInOptions::class)->available(config('app.url'), $address) as $card) {
        $user = AccountEmail::query($card['email'])->first();
        installationRequire($user && ! $user->isBlocked() && $user->cabinet() === $card['cabinet'], 'account mismatch');
        $paired[$card['cabinet']] = $user->getKey();
    }
    installationRequire(array_keys($paired) === ['admin', 'candidate', 'employer'], 'unpaired installation');

    return $paired;
}

/** Complete the partial mapping into a permutation. Never reuse a paired ID for another person. */
function publicationMap(array $from, array $to): array
{
    installationRequire(array_keys($from) === array_keys($to)
        && count(array_unique($from)) === count($from) && count(array_unique($to)) === count($to), 'ambiguous identities');
    $map = array_combine($from, $to);
    foreach (array_diff($to, $from) as $end) {
        $start = $end;
        while (in_array($start, $to, true)) {
            $start = $from[array_search($start, $to, true)];
        }
        $map[$end] = $start;
    }

    return $map;
}

/** Only the paired workspace is published. Imports, hosting state and login secrets stay with their installation. */
function publicationSchema(Connection $db): array
{
    // A future table must be reviewed before it can leave the workstation.
    $published = [
        'applications', 'avatar_assets', 'cabinet_notifications', 'candidate_activity_events',
        'candidate_favorites', 'candidate_occupation_references', 'candidate_privacy_requests',
        'candidate_profile_entries', 'candidate_profile_reviews', 'candidate_profiles', 'candidate_resume_grants',
        'candidate_resumes', 'candidate_saved_searches', 'categories', 'chat_contact_blocks', 'companies',
        'company_admin_reviews', 'company_catalog_selections', 'company_certifications', 'company_contacts',
        'company_documents', 'company_hiring_stages', 'company_invitations', 'company_member_jobs',
        'company_members', 'company_offices', 'company_profiles', 'company_social_links',
        'company_verification_documents', 'conversations', 'job_additional_categories', 'job_certifications',
        'job_detail_sections', 'job_form_departments', 'job_form_details', 'job_form_drafts', 'job_listings',
        'job_preference_weights', 'job_skill', 'job_types', 'managed_languages', 'media_assets',
        'media_attachments', 'message_attachments', 'messages', 'onboarding_progress', 'platform_content',
        'platform_content_revisions', 'platform_settings', 'profession_suggestions', 'recruitment_activities',
        'recruitment_candidate_list_members', 'recruitment_candidate_lists', 'recruitment_cases',
        'recruitment_documents', 'recruitment_interview_participants', 'recruitment_interviews',
        'recruitment_job_details', 'recruitment_notes', 'recruitment_notification_reads', 'recruitment_offers',
        'recruitment_saved_candidates', 'recruitment_scorecard_templates', 'recruitment_scorecards',
        'recruitment_stage_transitions', 'recruitment_stages', 'recruitment_talent_entries',
        'recruitment_talent_lists', 'recruitment_tasks', 'report_assignments', 'reports', 'resume_alerts',
        'resume_versions', 'seo_landing_pages', 'seo_metadata', 'seo_redirects', 'seo_revisions', 'seo_settings',
        'seo_templates', 'skill_synonyms', 'skill_user', 'theme_publications', 'themes', 'translation_glossary',
        'translation_revisions', 'translation_tasks', 'translation_versions', 'translator_grants', 'user_settings',
        'users',
    ];
    $tables = array_intersect_key(installationSchema($db), array_flip($published));
    foreach ($tables as $name => &$meta) {
        $omit = match ($name) {
            'users' => ['updated_at', 'password', 'remember_token', 'last_login_at', 'two_factor_secret', 'two_factor_version',
                'two_factor_recovery_codes', 'two_factor_confirmed_at', 'two_factor_last_step'],
            'user_settings', 'platform_settings', 'media_attachments' => ['id'],
            'job_listings' => ['views_count'],
            default => [],
        };
        $meta['key'] = match ($name) {
            'user_settings' => ['user_id'],
            'platform_settings' => ['key'],
            'media_attachments' => ['attachable_type', 'attachable_id', 'slot'],
            default => $meta['key'],
        };
        $meta['columns'] = array_values(array_diff($meta['columns'], $omit));
    }

    return $tables;
}

function publicationProject(string $name, array $row, array $references, array $maps): array
{
    foreach ($references as $column => $parent) {
        if (isset($row[$column])) {
            $row[$column] = $maps[$parent][$row[$column]] ?? $row[$column];
        }
    }
    foreach (['attachable', 'reportable'] as $prefix) {
        $type = $row[$prefix.'_type'] ?? '';
        $parent = match ($type) {
            'App\\Models\\Category' => 'categories',
            'App\\Models\\Company', 'App\\Models\\Companies\\Company' => 'companies',
            'App\\Models\\User', 'App\\Models\\Users\\User' => 'users',
            'App\\Models\\Candidate\\Profile', 'App\\Models\\CandidateProfiles\\Profile' => 'candidate_profiles',
            default => null,
        };
        if ($parent !== null) {
            $column = $prefix.'_id';
            $row[$column] = $maps[$parent][$row[$column]] ?? $row[$column];
        }
    }

    if ($name === 'candidate_activity_events' && $row['kind'] === 'profile_view') {
        $row['subject_id'] = $maps['users'][$row['subject_id']] ?? $row['subject_id'];
    }
    if ($name === 'user_settings') {
        $row['data'] = deploymentAccountPreferences($row['data']);
    }
    $fields = match ($name) {
        'candidate_profiles', 'candidate_profile_entries', 'job_form_details', 'job_form_drafts' => ['data'],
        'candidate_saved_searches' => ['filters'],
        'resume_alerts' => ['search_criteria'],
        'company_offices' => ['facility_ids'],
        default => [],
    };
    foreach ($fields as $field) {
        if (! isset($row[$field])) {
            continue;
        }
        $old = json_decode($row[$field], true, flags: JSON_THROW_ON_ERROR);
        $new = publicationJsonKeys([$field => $old], $maps)[$field];
        if ($new !== $old) {
            $row[$field] = deploymentDataJson($new);
        }
        if ($name === 'candidate_profile_entries' && $row['type'] === 'skill' && isset($new['skill_id'])) {
            $row['unique_key'] = (string) $new['skill_id'];
        }
    }

    return $row;
}

/** Keep the same relationships in JSON fields as in Eloquent relations. */
function publicationJsonKeys(array $data, array $maps): array
{
    $targets = deploymentDataJsonRelationships() + ['facility_ids' => 'reference_entries'];
    foreach ($data as $field => $value) {
        $parent = $targets[$field] ?? null;
        if ($parent && isset($maps[$parent])) {
            $resolve = static fn ($id) => is_numeric($id) ? ($maps[$parent][$id] ?? $id) : $id;
            $data[$field] = is_array($value) ? array_map($resolve, $value) : $resolve($value);
        } elseif (is_array($value)) {
            $data[$field] = publicationJsonKeys($value, $maps);
        }
    }

    return $data;
}

function publicationCatalog(Connection $db): array
{
    $keys = [];
    foreach (['categories' => ['slug'], 'skills' => ['name'], 'reference_entries' => ['kind', 'code']] as $name => $columns) {
        $keys[$name] = [];
        foreach (deploymentDataQuery($db, $name)->select(['id', ...$columns])->orderBy('id')->cursor() as $item) {
            $attributes = $item->getAttributes();
            $key = hash('sha256', installationJson(array_values(array_diff_key($attributes, ['id' => true]))));
            installationRequire(! isset($keys[$name][$key]), 'ambiguous catalog '.$name);
            $keys[$name][$key] = $attributes['id'];
        }
    }

    return $keys;
}

// Exchange numeric keys only. A matching sequence on two hosts does not identify a person.
function publicationIdentities(Connection $db): array
{
    $result = [];
    foreach (['users', 'candidate_profiles', 'companies'] as $name) {
        $links = deploymentDataQuery($db, 'deployment_data_links')->where('table_name', $name);
        $known = (clone $links)->where('source', 'jobboard.test:workspace')->pluck('source_key')->flip();
        $mapped = (clone $links)->where('source', 'jobboard.test:identities')->pluck('target_key', 'source_key')->all();
        $occupied = [];
        $last = 0;
        if ($known->isNotEmpty()) {
            foreach (deploymentDataQuery($db, $name)->select('id')->orderBy('id')->cursor() as $record) {
                $last = (int) $record->getAttribute('id');
                if (! $known->has(hash('sha256', installationJson(['id' => (string) $last])))) {
                    $occupied[] = $last;
                }
            }
        }
        $result[$name] = compact('mapped', 'occupied', 'last');
    }

    return $result;
}

/** Keys have already been projected through the original three-account permutation. */
function publicationAllocate(array $ids, array $identity): array
{
    $mapped = array_map('intval', $identity['mapped']);
    $occupied = array_flip($identity['occupied']);
    $reserved = array_flip($mapped);
    installationRequire(count($reserved) === count($mapped) && ! array_intersect_key($reserved, $occupied), 'invalid identity links');
    $last = max((int) $identity['last'], max($ids ?: [0]), max($mapped ?: [0]));
    $result = [];
    foreach ($ids as $id) {
        if (isset($mapped[$id])) {
            $result[$id] = $mapped[$id];
        } elseif (isset($occupied[$id]) || isset($reserved[$id])) {
            $result[$id] = ++$last;
        }
    }

    return $result;
}

function publicationExport(Connection $db, string $destination, array $paired, array $profiles, array $catalog, array $identities): array
{
    installationRequire($destination === 'https://jobboard.prus.dev' && config('app.url') === 'https://jobboard.test', 'wrong source');
    $local = publicationAccounts('127.0.0.1');
    $users = publicationMap($local, $paired);
    $from = $to = [];
    foreach (deploymentDataQuery($db, 'candidate_profiles')->whereIn('user_id', $local)->pluck('id', 'user_id') as $user => $id) {
        if (isset($profiles[$users[$user]])) {
            $from[] = $id;
            $to[] = $profiles[$users[$user]];
        }
    }
    $maps = ['users' => $users, 'candidate_profiles' => publicationMap($from, $to)];

    $allocations = [];
    foreach ($identities as $name => $identity) {
        $ids = deploymentDataQuery($db, $name)->orderBy('id')->pluck('id')->all();
        $base = array_map(static fn ($id) => $maps[$name][$id] ?? $id, $ids);
        $allocated = publicationAllocate($base, $identity);
        if ($allocated) {
            $allocations[$name] = $allocated;
            foreach ($ids as $index => $id) {
                if (isset($allocated[$base[$index]])) {
                    installationRequire(! in_array($id, $name === 'users' ? $local : ($name === 'candidate_profiles' ? $from : []), true), 'paired identity collision');
                    $maps[$name][$id] = $allocated[$base[$index]];
                }
            }
        }
    }

    foreach (publicationCatalog($db) as $name => $localKeys) {
        $maps[$name] = [];
        foreach ($localKeys as $key => $id) {
            $maps[$name][$id] = $catalog[$name][$key] ?? null;
        }
        installationRequire(! in_array(null, $maps[$name], true), 'missing catalog entries '.$name);
    }
    $schema = publicationSchema($db);
    $tables = [];
    $paths = [];
    $locations = ['countries' => [], 'regions' => [], 'cities' => []];
    foreach ($schema as $name => $meta) {
        $references = isset($maps[$name]) ? ['id' => $name] : [];
        foreach ($db->getSchemaBuilder()->getForeignKeys($name) as $key) {
            if (isset($maps[$key['foreign_table']])) {
                installationRequire($key['foreign_columns'] === ['id'], 'unexpected relationship '.$name);
                $references[$key['columns'][0]] = $key['foreign_table'];
            }
        }
        $tables[$name] = [];
        foreach (installationRows($db, $name, $meta, $destination) as $values) {
            $row = publicationProject($name, array_combine($meta['columns'], $values), $references, $maps);
            $tables[$name][] = array_values($row);
            $geo = $name === 'job_form_details' ? json_decode($row['data'] ?: '{}', true, flags: JSON_THROW_ON_ERROR) : $row;
            foreach (['country_id' => 'countries', 'registration_country_id' => 'countries', 'region_id' => 'regions', 'city_id' => 'cities'] as $field => $table) {
                if (! empty($geo[$field])) {
                    $locations[$table][(int) $geo[$field]] = true;
                }
            }
            if (($row['attachable_type'] ?? '') === 'App\\Models\\City') {
                $locations['cities'][$row['attachable_id']] = true;
            }
            foreach (publicationAttachments($name, $row) as $path) {
                if ($path !== null && $path !== '') {
                    $paths['private/'.$path] = true;
                }
            }
        }
    }

    return ['schema' => hash('sha256', installationJson($schema)), 'paired' => $paired, 'tables' => $tables, 'paths' => array_keys($paths), 'catalog' => hash('sha256', installationJson($catalog)),
        'geography' => publicationGeography($db, array_map('array_keys', $locations)),
        'allocations' => $allocations, 'overview' => publicationOverview()];
}

function publicationAttachments(string $table, array $row): Generator
{
    if (in_array($table, ['media_assets', 'avatar_assets', 'company_documents', 'company_verification_documents',
        'resume_versions', 'recruitment_documents'], true)) {
        yield $row['path'];
    } elseif ($table === 'message_attachments') {
        yield $row['storage_path'];
    } elseif ($table === 'applications') {
        yield $row['resume_path'];
    } elseif ($table === 'company_profiles') {
        foreach (array_keys(json_decode($row['media'] ?: '{}', true, flags: JSON_THROW_ON_ERROR)) as $file) {
            yield 'company-media/'.$row['company_id'].'/'.$file;
        }
    } elseif ($table === 'companies' && preg_match('~/(company-media/[0-9]+/[a-f0-9-]+\.\w+)$~D', $row['logo'] ?? '', $match)) {
        yield $match[1];
    } elseif (in_array($table, ['candidate_profiles', 'candidate_profile_entries'], true)) {
        $items = json_decode($row['data'] ?: '{}', true, flags: JSON_THROW_ON_ERROR);
        foreach (new RecursiveIteratorIterator(new RecursiveArrayIterator($items)) as $key => $value) {
            if (in_array($key, ['path', 'avatar_path', 'document_path'], true) && is_string($value) && str_starts_with($value, 'career-')) {
                yield $value;
            }
        }
    }
}

function publicationGeography(Connection $db, array $locations): array
{
    $result = [];
    foreach (['countries', 'regions', 'cities'] as $name) {
        $columns = $name === 'countries' ? ['id', 'code'] : ['id', 'source', 'external_id'];
        $ids = $locations[$name];
        sort($ids, SORT_NUMERIC);
        $hash = hash_init('sha256');
        foreach (array_chunk($ids, 400) as $chunk) {
            $records = deploymentDataQuery($db, $name)->whereKey($chunk)->orderBy('id')->get($columns);
            installationRequire(count($records) === count($chunk), 'missing location '.$name);
            foreach ($records as $record) {
                hash_update($hash, installationJson(array_map('strval', $record->getAttributes())));
            }
        }
        $result[$name] = ['ids' => $ids, 'hash' => hash_final($hash)];
    }

    return $result;
}

/** Compare the same business breakdowns as /admin. Host health and local primary keys intentionally differ. */
function publicationOverview(): array
{
    app()->setLocale('lt');
    $overview = app(DashboardOverview::class);
    $groups = $overview->read(['period' => 'all'], [], false);
    foreach ($overview->filters() as $name => $items) {
        $groups[$name] = $items->pluck('name')->sort(SORT_STRING)->values()->all();
    }

    return array_map(static fn ($values) => hash('sha256', installationJson($values)), $groups);
}
