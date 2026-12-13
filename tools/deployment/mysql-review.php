<?php

declare(strict_types=1);

use App\Models\Settings\PrivateImportRecord;
use Illuminate\Database\Connection as ReviewDatabase;

/** Only domain data is eligible. Jobs, access tokens and sessions must never be replayed. */
function reviewEligible(string $name): bool
{
    return ! in_array($name, [
        'private_import_queue', 'api_request_metrics', 'cache', 'cache_locks', 'failed_jobs', 'job_batches',
        'jobs', 'migrations', 'password_reset_tokens', 'personal_access_tokens', 'sessions',
        'deployment_data_links', 'translation_provider_credentials', 'idempotency_keys',
        'application_write_requests', 'resume_write_requests',
    ], true) && ! preg_match('/^(geography_city_search|job_listing_search)(?:_|$)/D', $name);
}

function reviewColumns(ReviewDatabase $db, string $table): array
{
    bridgeRequire(reviewEligible($table), 'ineligible entity');
    $schema = $db->getSchemaBuilder();
    $keys = collect($schema->getIndexes($table))->firstWhere('primary', true)['columns'];
    $exclude = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes',
        'two_factor_last_step', 'two_factor_confirmed_at', 'two_factor_version'];
    $fields = [];
    foreach ($schema->getColumns($table) as $column) {
        if ($column['generation'] === null && ! in_array($column['name'], $exclude, true)) {
            $fields[] = $column['name'];
        }
    }
    bridgeRequire($keys && ! array_diff($keys, $fields), 'missing key');

    return [$keys, $fields];
}

function reviewGroupKey(string $table): string
{
    return match ($table) {
        'occupation_reference_links' => 'occupation_id',
        'occupation_terms', 'occupation_synonyms' => 'reference_id',
        default => 'id',
    };
}

function reviewCanonical(string $name, array $row): string
{
    // Installation times on identical dictionary rows are not editorial changes.
    if (in_array($name, bridgeCatalogs(), true) || in_array($name, ['countries', 'regions', 'avatar_assets', 'categories', 'media_assets'], true)) {
        unset($row['created_at'], $row['updated_at']);
    }
    if (reviewGroupKey($name) !== 'id') {
        unset($row['id']);
    }
    // OccupationIndex derives the ordering bytes from the host ICU version.
    if ($name === 'occupation_terms') {
        unset($row['sort_key']);
    }
    ksort($row);
    foreach ($row as $key => $value) {
        if ($value !== null) {
            $row[$key] = is_float($value) ? json_encode($value, JSON_THROW_ON_ERROR) : (string) $value;
        }
    }

    return json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/** Match a catalog by primary-key intervals, so identical data never leaves the machine. */
function reviewDigest(string $name, array $rows): string
{
    $values = array_map(static fn ($row) => reviewCanonical($name, $row), $rows);
    sort($values, SORT_STRING);

    return hash('sha256', implode("\n", $values));
}

function reviewReceive(ReviewDatabase $db, array $input): array
{
    bridgeRequire($db->getDriverName() === 'mariadb', 'target driver');
    $different = [];
    $proof = hash_init('sha256');
    $pending = [];
    $read = 0;
    $source = $input['source'];
    bridgeRequire(preg_match('/^[a-z0-9_-]{1,96}$/D', $source) === 1, 'source');
    foreach ($input['groups'] as $group) {
        $table = $group['table'];
        [$keys, $columns] = reviewColumns($db, $table);
        if (isset($group['ranges'])) {
            bridgeRequire($keys === ['id'] && in_array($table, bridgeCatalogs(), true), 'unexpected range');
            foreach ($group['ranges'] as [$lo, $hi, $digest]) {
                $rows = deploymentDataQuery($db, $table)->select($columns)->whereBetween(reviewGroupKey($table), [$lo, $hi])
                    ->orderBy('id')->get()->map(static fn ($row) => $row->getAttributes())->all();
                hash_update($proof, json_encode([$lo, $hi, $digest], JSON_THROW_ON_ERROR));
                if (! hash_equals($digest, reviewDigest($table, $rows))) {
                    $different[] = [$lo, $hi];
                }
            }

            continue;
        }
        $first = reviewGroupKey($table) === 'id' ? $keys[0] : reviewGroupKey($table);
        $current = [];
        $query = deploymentDataQuery($db, $table)->select($columns)->whereIn($first, array_unique(array_column($group['rows'], $first)));
        foreach ($query->cursor() as $item) {
            $row = $item->getAttributes();
            $current[reviewCanonical($table, $row)] = true;
        }
        foreach ($group['rows'] as $row) {
            bridgeRequire(! array_diff(array_keys($row), $columns) && ! array_diff($columns, array_keys($row)), 'column mismatch '.$table);
            $read++;
            if (isset($current[reviewCanonical($table, $row)])) {
                continue;
            }
            $raw = json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $fingerprint = hash_hmac('sha256', $source."\0".$table."\0".$raw, config('app.key'));
            $pending[$fingerprint] = [$table, $raw];
        }
    }
    foreach (array_chunk($pending, 150, true) as $batch) {
        $db->transaction(static function () use ($batch, $source) {
            $read = static fn () => PrivateImportRecord::query()->where('source', $source)
                ->whereIn('fingerprint', array_keys($batch))->get()->keyBy('fingerprint');
            $known = $read();
            $insert = [];
            foreach ($batch as $key => [$name, $raw]) {
                if (! isset($known[$key])) {
                    $entry = new PrivateImportRecord;
                    $entry->forceFill(['source' => $source, 'entity' => $name, 'fingerprint' => $key,
                        'encrypted_record' => $raw, 'created_at' => now()]);
                    $insert[] = $entry->getAttributes();
                }
            }
            if ($insert) {
                PrivateImportRecord::query()->insert($insert);
            }
            $saved = $read();
            foreach ($batch as $key => [$name, $raw]) {
                bridgeRequire(isset($saved[$key]) && $saved[$key]->entity === $name
                    && hash_equals($raw, $saved[$key]->encrypted_record), 'queue verification');
            }
        });
    }

    return ['complete' => true, 'proof' => hash_final($proof), 'different' => $different, 'checked' => $read, 'pending' => count($pending)];
}

/** Only return counts. The server alone can open the pending records. */
function reviewAudit(): array
{
    $counts = ['total' => 0, 'users' => 0, 'jobs' => 0];
    foreach (PrivateImportRecord::query()->lazyById(100) as $record) {
        $value = $record->encrypted_record;
        $mac = hash_hmac('sha256', $record->source."\0".$record->entity."\0".$value, config('app.key'));
        bridgeRequire(hash_equals($record->fingerprint, $mac), 'invalid private import');
        $counts['total']++;
        if ($record->entity === 'users') {
            $row = json_decode($value, true, flags: JSON_THROW_ON_ERROR);
            bridgeRequire(! array_intersect(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'], array_keys($row)), 'authentication material');
            $counts['users']++;
        } elseif ($record->entity === 'job_listings') {
            $counts['jobs']++;
        }
    }

    return $counts;
}

/** Drop only pending link/index entries whose complete natural record already exists. */
function reviewResolveMatches(ReviewDatabase $db, string $source): array
{
    $matched = 0;
    foreach (['occupation_reference_links', 'occupation_terms', 'occupation_synonyms'] as $name) {
        $key = reviewGroupKey($name);
        $queue = PrivateImportRecord::query()->where('source', $source)->where('entity', $name);
        $queue->chunkById(600, static function ($items) use ($db, $key, $source, $name, &$matched) {
            $db->transaction(static function () use ($db, $key, $source, $name, $items, &$matched) {
                $values = [];
                foreach ($items as $item) {
                    $raw = $item->encrypted_record;
                    $mac = hash_hmac('sha256', $source."\0".$name."\0".$raw, config('app.key'));
                    bridgeRequire(hash_equals($mac, $item->fingerprint), 'fingerprint mismatch');
                    $values[$item->getKey()] = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
                }
                $current = [];
                $query = deploymentDataQuery($db, $name)->whereIn($key, array_unique(array_column($values, $key)));
                foreach ($query->sharedLock()->cursor() as $row) {
                    $current[reviewCanonical($name, $row->getAttributes())] = true;
                }
                $ids = array_keys(array_filter($values, static fn ($row) => isset($current[reviewCanonical($name, $row)])));
                if ($ids) {
                    $matched += PrivateImportRecord::query()->where('source', $source)->where('entity', $name)->whereKey($ids)->delete();
                }
            });
        });
    }

    return ['complete' => true, 'already_present' => $matched];
}
