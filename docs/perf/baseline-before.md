# Performance baseline: BEFORE the refactor

Measured on the untouched code with `tools/perf/measure.php` (see `tools/perf/README.md`).

```
php tools/perf/measure.php --label=before --out=docs/perf/results-before.json --explain
```

* Raw data: `docs/perf/results-before.json`; query plans: `docs/perf/plans-before.txt`.
* Code under test: git `fd5eb664ac06a0716d794ff49a1718db17456ce5`; `git status` of `app/ routes/ resources/ database/ config/ bootstrap/` was empty before and after the run, and `git diff c5c3f6b fd5eb664ac -- app routes resources database config bootstrap` is empty: these paths are identical to the commit that was HEAD when the session started (the three commits in between only touched `.gitignore` and `GATES.md`).
* 1 warmup run + 5 timed runs per endpoint, medians reported. Query counts, duplicate counts, body sizes and statuses were identical in a second full run (0 differences); wall times of the endpoints above 5 ms differed by -3 % to +4 %. Differences below about 0.3 ms are noise.
* Result: 41 endpoints (all 30 API routes, several with more than one variant), **0 unexpected statuses, 0 server errors (no endpoint returns 500)**.

## Environment

| Item | Value |
| --- | --- |
| PHP | 8.6.0 CLI (NTS, arm64), opcache for CLI off, JIT off, no Xdebug/pcov, memory_limit 256M |
| SQLite (library PHP links, `SELECT sqlite_version()`) | 3.45.2 |
| Laravel | 13.46.0 |
| OS | Darwin 27.3.0 arm64 |
| Node / npm (suite runs) | 26.14.0 / 12.2.3 |
| Pinned for the run | cache/session/mail = array, queue = sync, log = null, `BCRYPT_ROUNDS=4`, `APP_DEBUG=true`, Carbon frozen at 2026-12-01 12:00:00 UTC, Sanctum Bearer tokens (no cookie/stateful mode) |
| Database | fresh temporary SQLite file built with `migrate:fresh`; no `ANALYZE`; only the primary keys and the `unique` indexes of the migrations exist |

The `sqlite3` command line tool on this machine is a different (newer) version than the library inside PHP; the PHP value above is the one that matters.

## Dataset (seed 20261209, fingerprint `c8810081d1929c6d0cbadf2a1bbbcc0f9e247d78`)

| Table | Rows |
| --- | --- |
| users | 840 (40 employers, 800 seekers) |
| companies | 40 (one per employer) |
| categories / job_types / skills | 8 / 6 / 120 |
| job_listings | 1,500 (1,200 active, 300 closed) |
| job_skill | 6,055 (avg 4.04 per job, 0-8) |
| skill_user | 4,986 (avg 6.2 per seeker) |
| applications | 6,000 (unique per job + user) |
| conversations / messages | 300 / 6,000 |
| resume_alerts | 30 |
| personal_access_tokens | 4 |

Skewed fixtures: busiest employer = 129 jobs and 528 applications; busiest seeker = 109 applications; hottest job = 74 applications; hot conversation = 500 messages. Every row has an explicit id; a refactor must load identical data (see the invariants in `tools/perf/README.md`).

## Endpoints

Queries include Sanctum's 3 statements per authenticated request (token lookup, user lookup, `UPDATE personal_access_tokens SET last_used_at`). "Duplicate stmts" = queries minus distinct SQL texts. "Peak MB" = extra peak memory during the request. Every request ran inside a rolled-back transaction.

| Endpoint | Status | Queries | Duplicate stmts | SQL ms | Wall ms | Peak MB | Body bytes |
| --- | --- | --- | --- | --- | --- | --- | --- |
| `jobs.index` | 200 | 6 | 0 | 0.40 | 2.17 | 0.28 | 16,492 |
| `jobs.index.page-100` | 200 | 6 | 0 | 1.35 | 3.18 | 0.31 | 16,467 |
| `jobs.index.search` | 200 | 6 | 0 | 1.53 | 3.15 | 0.23 | 16,460 |
| `jobs.index.boolean` | 200 | 1 | 0 | 0.67 | 0.94 | 0.03 | 566 |
| `jobs.index.category` | 200 | 6 | 0 | 0.39 | 1.94 | 0.23 | 16,425 |
| `jobs.index.type` | 200 | 6 | 0 | 0.39 | 2.01 | 0.26 | 16,349 |
| `jobs.index.combined` | 200 | 6 | 0 | 0.44 | 2.06 | 0.24 | 15,673 |
| `jobs.show` | 200 | 5 | 0 | 0.10 | 0.56 | 0.05 | 1,390 |
| `companies.index` | 200 | 2 | 0 | 1.16 | 1.86 | 0.07 | 7,699 |
| `companies.show` | 200 | 4 | 0 | 0.16 | 9.68 | 0.62 | 131,258 |
| `categories.index` | 200 | 1 | 0 | 0.01 | 0.43 | 0.04 | 1,153 |
| `job-types.index` | 200 | 1 | 0 | 0.01 | 0.37 | 0.03 | 799 |
| `user.employer` | 200 | 5 | 0 | 0.16 | 0.73 | 0.05 | 655 |
| `user.seeker` | 200 | 5 | 0 | 0.16 | 1.15 | 0.08 | 1,867 |
| `conversations.index.employer` | 200 | 8 | 0 | 1.00 | 6.54 | 0.38 | 49,458 |
| `conversations.index.seeker` | 200 | 8 | 0 | 0.70 | 2.99 | 0.15 | 16,580 |
| `conversations.show` | 200 | 6 | 0 | 0.45 | 31.77 | 1.57 | 234,245 |
| `skills.search` | 200 | 4 | 0 | 0.11 | 1.24 | 0.07 | 2,295 |
| `employer.applications` | 200 | 7 | 0 | 1.58 | 41.22 | 3.34 | 439,016 |
| `seeker.applications` | 200 | 6 | 0 | 0.65 | 11.65 | 1.03 | 200,385 |
| `candidates.search` | 200 | 6 | 0 | 98.84 | 105.07 | 0.57 | 22,525 |
| `candidates.boolean` | 200 | 6 | 0 | 118.85 | 126.31 | 0.69 | 26,813 |
| `candidates.skills` | 200 | 6 | 0 | 4.76 | 12.24 | 0.70 | 28,568 |
| `candidates.search+skills` | 200 | 6 | 0 | 103.38 | 111.12 | 0.71 | 28,211 |
| `jobs.matches` | 200 | 9 | 0 | 6.02 | 13.69 | 0.70 | 27,553 |
| `alerts.index` | 200 | 4 | 0 | 0.11 | 0.95 | 0.06 | 2,166 |
| `jobs.store` | 201 | 28 | 14 | 0.34 | 1.95 | 0.12 | 932 |
| `jobs.update` | 200 | 27 | 14 | 0.33 | 1.90 | 0.11 | 921 |
| `jobs.destroy` | 200 | 6 | 0 | 1.32 | 1.87 | 0.04 | 38 |
| `jobs.apply` | 201 | 12 | 3 | 0.40 | 3.71 | 0.35 | 2,163 |
| `companies.store` | 201 | 5 | 0 | 0.06 | 0.91 | 0.06 | 248 |
| `companies.update` | 200 | 5 | 0 | 0.11 | 0.79 | 0.06 | 294 |
| `chat.send` | 201 | 8 | 0 | 0.15 | 0.99 | 0.06 | 531 |
| `chat.start` | 201 | 15 | 1 | 0.20 | 1.47 | 0.07 | 1,994 |
| `skills.store` | 201 | 5 | 0 | 0.12 | 0.70 | 0.06 | 121 |
| `profile.skills` | 200 | 22 | 14 | 0.32 | 1.40 | 0.07 | 259 |
| `alerts.store` | 201 | 4 | 0 | 0.10 | 0.73 | 0.06 | 218 |
| `alerts.destroy` | 204 | 5 | 0 | 0.10 | 0.60 | 0.03 | 0 |
| `auth.register` | 201 | 6 | 0 | 0.21 | 1.75 | 0.05 | 520 |
| `auth.login` | 200 | 4 | 0 | 0.18 | 1.95 | 0.08 | 1,937 |
| `auth.logout` | 200 | 4 | 0 | 0.10 | 0.55 | 0.03 | 37 |
| **total** |  | **292** | **46** | **347.42** | **516.29** |  | **1,331,281** |

Notes on the table:

* `jobs.index.boolean` is cheap only because it matches nothing: `JobListing::scopeFilter()` passes the whole search string to `whereContains()`, so `PHP AND Laravel` is searched as one literal phrase and returns an empty page (1 query, 566 bytes). Only the candidate search parses Boolean operators.
* Six write endpoints run 2 more queries on the first call in a process (`jobs.store` 30 vs 28, `jobs.apply` 14 vs 12, `companies.store` 7 vs 5, `chat.send` 10 vs 8, `chat.start` 17 vs 15, `alerts.store` 6 vs 4): Eloquent's one-time table introspection (`pragma_table_xinfo`, `sqlite_master`) on the first insert into a table. The table shows the steady state; `queries_warmup` in the JSON holds the cold counts.

## Top findings

1. **Writes that touch skills are the worst query counts, all from duplicates.** `jobs.store` 28, `jobs.update` 27 and `profile.skills` 22 queries, 14 duplicate statements each. With 8 skills, validation runs `select count(*) from "skills" where "id" = ?` once per id (the `exists:skills,id` rule on `skills.*`) and `sync()` issues one `insert into job_skill / skill_user` per id. The other duplicates: `jobs.apply` (3x `select * from users where id = ?` and 2x `select * from job_listings where id = ?`, lazy loads) and `chat.start` (2x `select * from users where id in (1)`). That is all 46 duplicate statements; no read endpoint has any, because every list eager-loads its relations (reads need 1-9 queries).
2. **Candidate search is the slowest thing by far: about 100-120 ms of SQL per request.** `candidates.search`, `candidates.boolean` and `candidates.search+skills` spend 98.8, 118.8 and 103.4 ms in SQL, 321.1 ms of the 347.4 ms total SQL time of all 41 endpoints (92.4 %). The plan is `SCAN users` with a correlated `exists (... skill_user ...)` subquery per user that runs `SCAN skill_user` (about 5,000 rows) for every one of the 800 seekers, because `skill_user` has no index on `user_id` (and `LIKE '%term%'` cannot use an index anyway). `candidates.skills` and `jobs.matches` (4.8 and 6.0 ms) are the same shape but with `skill_id` conditions that SQLite answers with a transient automatic covering index built per query.
3. **No foreign-key columns are indexed.** `docs/perf/plans-before.txt` shows 104 `SCAN` steps and 31 `USE TEMP B-TREE` steps over the 41 endpoints, including `SCAN job_listings` + temp b-tree for every job list (`WHERE status = ? ORDER BY created_at DESC, id DESC`, 1,500 rows sorted for 10 results; page 100 costs 1.35 ms of SQL against 0.40 ms for page 1), `SCAN applications` for `job_id IN (...)`, `SCAN job_skill` for the skills of every job list, `SCAN companies` for the `user_id` lookup that employer controllers run (applications list, job ownership checks, job create), `SCAN conversations` and `SCAN messages` (window function over all messages of the user's conversations) for the conversation list, and `companies.index` scanning `job_listings` once per company for `jobs_count`. At 1,500 jobs these are still milliseconds; they grow linearly with the data.
4. **Biggest bodies are unbounded lists.** `employer.applications` returns every job of the employer with every application and applicant: 439,016 bytes (129 jobs, 528 applications), 41 ms wall, 3.3 MB peak. `conversations.show` returns all 500 messages with sender: 234,245 bytes, 32 ms, 1.6 MB. `seeker.applications` 200,385 bytes (109 applications with job and company), `companies.show` 131,258 bytes (all active jobs of the company with category and type), `conversations.index.employer` 49,458 bytes (all of the employer's conversations, not paginated). Together these five endpoints are 1,054,362 of the 1,331,281 body bytes (79 %). Paginated lists are small: jobs 16.5 KB per page of 10, candidates 22-29 KB per page of 15 (the job description is part of every list item).
5. **Outside the candidate search, wall time is PHP work on large result sets, not SQL; and every authenticated call pays 3 Sanctum queries.** Excluding the candidate endpoints, the slowest are `employer.applications` 41.2 ms, `conversations.show` 31.8 ms, `jobs.matches` 13.7 ms, `candidates.skills` 12.2 ms, `seeker.applications` 11.7 ms and `companies.show` 9.7 ms, while their SQL is 0.2-6.0 ms (under 6 % of wall for the three biggest bodies; model hydration and JSON encoding are the likely remainder, inferred and not profiled); every other endpoint answers in under 7 ms. Each authenticated request spends 3 of its queries on the token lookup, the user lookup and a `last_used_at` UPDATE (a write, even on GET); employer controllers then load the user's company with an unindexed `user_id` lookup (`SCAN companies`).

Not a bug but worth knowing: all numbers are in-process on a warm CLI process (opcache off, no HTTP, no PHP-FPM), so absolute milliseconds understate a real deployment; the query, duplicate and byte columns transfer directly.

## Regression-contract baselines (`.unlazy/checks`)

Run from the project root on the same untouched code (`node .unlazy/checks/<name>.mjs`, each exit code 0):

| Check | Result | Detail |
| --- | --- | --- |
| structure | PASS | one `composer.json` + one `package.json` |
| tailwind | PASS | tailwindcss 4.3.5, 23 templates, 2,478 class tokens, 29 class lists in scripts |
| hygiene | PASS | 27 frontend files scanned |
| routes | PASS | 30 controller routes checked (30 API routes) |
| php-tests | PASS | PHPUnit: 133 tests passed; method coverage 97/97, statements 774/774, 48 files, 16 regression entries (pcov) |
| js-tests | PASS | Vitest: 161 tests passed, 27 files; functions 224/224, lines 100 %, statements 100 %, branches 98.76 %, 24 regression entries |
| build | PASS | `npm run build` (Vite 8): 20 manifest entries, no warnings |
| live-smoke.sh | PASS | `https://jobboard.test` and Mailpit responded; `LIVE SMOKE OK` (applied to job 86, employer mail count 4 -> 5). By design it creates a real application and resume file on the live site: the live `applications` table went from 3 to 4 rows during this run; `db-fingerprint.php` shows no other change to the live database. It ran between the first and the final harness runs and is not part of the harness: the harness never reads or writes the live database, and the isolation snapshots below bracket only the final `before` and repeat runs (the live-database SHA-1 differs from the very first snapshot only because of this smoke run). |

Production bundle (after `build.mjs`, measured by summing `public/build/assets/*.js` and `*.css` with raw bytes and `zlib` gzip level 9; the 489,047-byte `hero_background` PNG is not included):

| Asset | Files | Raw bytes | Gzip bytes |
| --- | --- | --- | --- |
| JavaScript total | 17 | 247,165 | 92,369 |
| CSS total | 2 | 77,759 | 13,206 |
| entry `app-*.js` (Vue, router, Pinia, axios) | 1 | 181,050 | 66,497 |
| entry `tailwind-*.css` | 1 | 77,669 | 13,122 |
| entry `app-*.css` (SCSS) | 1 | 90 | 84 |

## Isolation proof for the harness runs

* `database/database.sqlite`: SHA-1 of the file and `.unlazy/checks/db-fingerprint.php` output identical before and after the full `before` run and the repeat run (the harness also records `isolation.live_database_sha1_unchanged = true`).
* `storage/app`, `storage/framework/{views,cache,sessions}` and `storage/logs`: no file added, changed or removed (`isolation.storage_changes = []`).
* Every request ran inside a rolled-back transaction: the dataset counts and fingerprint were recomputed after the run and are unchanged (`dataset.unchanged_after_run = true`; a negative control that edits one row makes the check return false).
* The temporary directory (SQLite file, uploaded resumes, compiled views) was removed on exit; none was left behind.
