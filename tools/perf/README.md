# Performance harness

Measures every API endpoint in-process (no web server): query count, SQL time, wall time,
peak memory, response size and duplicate statements (the N+1 indicator), on a fixed
dataset in a throw-away SQLite file. Use it to prove a refactor made things better, not
worse.

```
tools/perf/
  measure.php     runner (boots the app, runs requests through the HTTP kernel)
  dataset.php     deterministic dataset + environment pinning
  endpoints.php   manifest of all endpoints, with representative parameters
  compare.php     before/after table (markdown)
```

Output lives in `docs/perf/`: `results-<label>.json`, `plans-<label>.txt`,
`baseline-before.md`.

## Before / after workflow

Run from the project root, with the same PHP version both times (the project pins PHP 8.6;
EnvKit chooses it from the lower-case `envkit` directory in the path).

```
# 1. on the untouched code
php tools/perf/measure.php --label=before --out=docs/perf/results-before.json --explain

# 2. refactor, then (fill in `path_v1` in endpoints.php first when the API moved to /api/v1)
php tools/perf/measure.php --label=after --out=docs/perf/results-after.json --explain [--api=v1]

# 3. compare
php tools/perf/compare.php docs/perf/results-before.json docs/perf/results-after.json [--strict]
```

`compare.php` prints a markdown table (`before → after (delta)` per endpoint and totals) and
a Notes section: dataset mismatch, missing endpoints, changed statuses, endpoints that need
more queries. `--strict` turns those into exit code 1. With one file it prints a plain table.

## Flags (`measure.php`)

| Flag | Meaning |
| --- | --- |
| `--label=<name>` | Label stored in the JSON; also names `plans-<label>.txt`. Default `run`. |
| `--out=<file>` | Write results as JSON. Relative paths resolve against the project root. |
| `--runs=<n>` | Timed runs per endpoint after 1 warmup run; the median is reported. Default 5. |
| `--explain` | Write `EXPLAIN QUERY PLAN` for every distinct SQL statement of every endpoint to `docs/perf/plans-<label>.txt`, and add `full_scans` / `temp_btree` counts to the JSON. |
| `--endpoint=<text>` | Only endpoints whose name or path contains the text (comma separated list allowed), e.g. `--endpoint=jobs.index`. |
| `--api=v1` | Use each entry's `path_v1` (and optional `query_v1` / `body_v1`). Entries whose `path_v1` is still `null` are skipped with a warning and listed under `skipped`. |
| `--keep-db` | Keep the temporary directory (SQLite file, uploads) and print where it is, for ad-hoc `sqlite3` inspection. |
| `--dataset-only` | Build the dataset, print its counts, fingerprint and fixtures, and exit. |
| `--dump-sql` | Print every SQL statement of every run (warmup included) to stderr; use it to see which queries an endpoint runs. |
| `--quiet` | No progress output. |

Point `TMPDIR` (Windows: `TEMP` or `TMP`) at a directory of your choice to control where the temporary
database goes (`sys_get_temp_dir()`); it is always removed on exit unless `--keep-db` is given.

## What is measured

Per endpoint (one JSON object each):

| Field | Meaning |
| --- | --- |
| `queries` | SQL statements executed (Laravel `DB::listen`), including Sanctum's token lookup and `last_used_at` update. `BEGIN`/`ROLLBACK` are not counted. |
| `sql_ms` | Sum of the time of those statements (median of the timed runs). |
| `wall_ms` | `handle()` plus `terminate()` of the HTTP kernel, `hrtime`, median of the timed runs. |
| `peak_bytes` | `memory_get_peak_usage()` during the request minus usage before it, after `memory_reset_peak_usage()`. |
| `body_bytes` | Length of the response body. |
| `status`, `expect`, `status_ok` | Actual and expected HTTP status. Anything unexpected is listed under `unexpected_status` (usually a fixture bug); a 5xx is listed under `server_errors` with the exception class and message. |
| `duplicate_statements` | `queries - distinct SQL texts`. Statements with the same SQL text but different bindings (lazy loading in a loop) count as duplicates, which is the N+1 signature. This is the number shown in the tables. |
| `duplicate_statements_exact` | Same, but SQL text plus bindings must match (pure repetition). |
| `top_repeated` | The most repeated SQL texts and their counts. |
| `queries_stable` | `false` when the query count differed between the timed runs (never expected). |
| `queries_warmup` | Query count of the first (warmup) run. It can be 2 higher than `queries` for the first insert into a table (Eloquent's one-time schema introspection); `queries` is the steady state. |

Also recorded: PHP, SQLite (the library PHP links against, from `SELECT sqlite_version()`),
Laravel and OS versions, the git HEAD and whether `app/ routes/ resources/ database/ config/ bootstrap/`
had uncommitted changes, dataset counts and fingerprint, and an isolation report.

## How a run is kept honest

* A temporary directory (`sys_get_temp_dir()/jobboard-perf-*`) holds the SQLite database, uploaded
  files and compiled Blade views. The environment is pinned in `dataset.php` before the app boots
  (`DB_DATABASE`, `CACHE_STORE=array`, `SESSION_DRIVER=array`, `MAIL_MAILER=array`,
  `QUEUE_CONNECTION=sync`, `LOG_CHANNEL=null`, `BCRYPT_ROUNDS=4`, `APP_DEBUG=true`) in
  `putenv`, `$_ENV` and `$_SERVER`, so `.env` cannot override it. After boot the runner aborts
  unless the default connection is exactly that file, then runs `migrate:fresh` on it.
* `database/database.sqlite` and `storage/` are never written: the result JSON records
  `isolation.live_database_sha1_unchanged` and `isolation.storage_changes`. If the running
  dev site writes sessions or logs at the same moment, those entries can flag its writes, not
  the harness's.
* Carbon is frozen at `2026-12-01 12:00:00 UTC`, so `diffForHumans()` and new timestamps do not
  change the response sizes from one day to the next.
* Every request, reads included, runs inside a database transaction that is rolled back, so each
  run sees identical data (Sanctum updates `last_used_at` on every authenticated request).
  Authentication guards are reset after each request (Sanctum caches the user).
* Requests carry `Authorization: Bearer <token>` and no `Origin`/`Referer`, so Sanctum's stateful
  (cookie) mode is not triggered. Authenticated actors are `employer` (the busiest employer),
  `seeker` (the busiest seeker), plus `employer_light` / `seeker_light` for writes that need an
  employer without a company or a seeker who has not applied yet.
* At the end of a run the dataset counts and fingerprint are recomputed; `dataset.unchanged_after_run` in the JSON proves that every request really was rolled back.
* EXPLAIN runs on the first (warmup) run, with the listener muted, before the rollback.
* It is not a web-server benchmark: opcache for the CLI is usually off, there is no HTTP, TLS,
  PHP-FPM or Vite. Compare numbers from the same machine, with nothing heavy running; trust
  query/duplicate/byte columns over millisecond deltas of sub-millisecond endpoints.

## Dataset invariants

The "after" run must measure the same data. `dataset.php` builds it from seed `20261209`
(`Random\Randomizer` with `Mt19937`, integer-only skewing, so it is identical on every platform):

| Table | Rows |
| --- | --- |
| employers (users 1-40) / companies | 40 / 40 |
| seekers (users 41-840) | 800 |
| categories / job types / skills | 8 / 6 / 120 |
| job listings | 1500 (1200 active, 300 closed), 0-8 skills each, average 4.0 (about 6055 rows) |
| seeker skills | 0-12 each, average 6 (about 4986 rows) |
| applications | 6000, unique per job and user, statuses 50 % pending / 25 % reviewed / 15 % rejected / 10 % hired, `resume_path` strings only |
| conversations / messages | 300 / 6000 (one hot conversation holds 500 messages) |
| resume alerts | 30 |
| personal access tokens | 4 |

Distributions are skewed on purpose: the busiest employer has 129 jobs and 528 applications, the
busiest seeker 109 applications, the hottest job 74 applications. `dataset.fingerprint` in the
result JSON is a SHA-1 over the invariant columns of every table; `compare.php` reports a mismatch.

If a refactor adds a NOT NULL column without a default, `dataset.php` fills it with a type default
(`0`, `''`, `'{}'` or the frozen timestamp) and lists it under `dataset.auto_filled` - it never
changes the invariant values. If a refactor renames or drops a table or column that the dataset
inserts, adapt `dataset.php` once (keeping the values identical), note it in its header, and re-run
both measurements.

## Endpoint manifest

`endpoints.php` returns a function of the dataset context. Each entry has `name` (the stable key
for pairing runs - do not rename), `method`, `path`, `path_v1` (`null` until the `/api/v1/...` path
exists), `actor` (`guest|employer|seeker`, optional `token` override), `query`, `body`, `expect`
(healthy status) and optional `files` (fresh `UploadedFile::fake()` per run) and `setup` (runs inside
the rolled-back transaction before measuring). Add new endpoints there with a new `name`.

Known behaviours of the code at the time of the first baseline are recorded in
`docs/perf/baseline-before.md` (for example that the job search treats a Boolean query as one
literal phrase).
