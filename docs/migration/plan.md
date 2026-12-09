# Staged plan: from the audited baseline to the modular, localized, tested application

Leaf 1.1.3, document 4 of 4 (companions: `inventory.md`, `strings-inventory.md`, `test-contract.md`). Baseline: `main` at `fd5eb66`, audit date 2026-12-09. This is the baseline plan; leaf 1.6.1 owns later edits of this file (it records outcomes at the end).

This plan does not replace the driver's `.unlazy/backend-modernization/PLAN.md`. It maps that contract (leaf ids 1.1.1 to 1.6.1, waves 1 to 11, 51 contract rows C1 to C51) onto the seven stages of the owner's program, adds the file-ownership and gate detail that the dispatch table leaves open, and lists the conflicts I found in the dispatch table (section 2). Where a statement below needs the driver to amend the dispatch table, it is labelled A1 to A12 (ownership) or D1 to D6 (decision). Per PLAN.md the driver records amendments in `status.log` and applies them to the dispatch table; I do not edit PLAN.md.

Evidence labels as in the other documents: READ (read at the cited line), RAN (read-only command, output seen), MEASURED (another agent's harness numbers), UNVERIFIED (prediction). No gate, PHPUnit or Vitest run was executed for this document.

## 1. Stages, leaves and waves at a glance

| Stage | Meaning | PLAN tree ids | Waves | Execution | Commit (owner decision) |
|---|---|---|---|---|---|
| Stage 0 | Baseline: measurements, compatibility facts, inventories, `.gitignore` | 1.1 (1.1.1, 1.1.2, 1.1.3, 1.1.4) | 1 | parallel, disjoint files | driver, `git commit --only -- <paths>` on `main` |
| Stage 1 | Serial foundation: installs, enums, exceptions and the error envelope, correlation id, locale, limiters, ETag, resource conventions, routes split with `/api/v1` and deprecated aliases, Model strictness, static analysis, search infrastructure | 1.2 (1.2.1, 1.2.2, 1.2.3) | 2, 3 | 1.2.1 first (wave 2, owns the lockfile), then 1.2.2 and 1.2.3 together (wave 3) | per stage |
| Stage 2 | Backend modules with disjoint files: tests first, Policies, Rules, FormRequests, DTOs, Actions, Queries and Filters, Resources, thin controllers | 1.3.1, 1.3.2, 1.3.3, 1.3.4 (children of 1.3) | 4, 5 | 1.3.1, 1.3.2 and 1.3.4 in wave 4; 1.3.3 in wave 5 (needs 1.3.1) | per stage |
| Stage 3 | Serial integration: EXPLAIN and indexes, caching, queued mail, seeder composition, after-measurements | 1.3.5 (child of 1.3) | 6 | one leaf | per stage |
| Stage 4 | Frontend: serial foundation, then views in parallel (English keys only) | 1.4 (1.4.1, then 1.4.2, 1.4.3, 1.4.4) | 7, 8 | 1.4.1 alone, then three parallel leaves | per stage |
| Stage 5 | Parallel finish: translations for the other ten locales, CI and E2E, then architecture and i18n checks | 1.5 (1.5.1, 1.5.2, 1.5.3, 1.5.5, then 1.5.4) | 9, 10 | translation groups and 1.5.5 in wave 9; 1.5.4 in wave 10 | per stage |
| Stage 6 | Docs, API documentation, final report with before and after numbers | 1.6 (1.6.1) | 11 | one leaf | per stage |

Root of the tree: 1 (JobBoard backend modernization). Node ledgers exist for 1.1 and 1.2 only at the time of writing (`ls .unlazy/backend-modernization/gates`: `leaf-1.1.1` to `leaf-1.1.4`, `leaf-1.2.1` to `leaf-1.2.3`, `node-1.1`, `node-1.2`); gates for 1.3 onwards are not written yet, so the exit gates below are what I propose those ledgers contain, not a description of existing files.

Owner decisions that bind every stage (recorded in the brief of this leaf and in `PLAN.md:28`): commit per verified stage directly on `main` with `git commit --only -- <own paths>` (the driver commits, leaves never run git write commands); at the very end the driver pushes a separate branch `refactor/laravel-audit` (no PR, no merge) to run GitHub Actions; SQLite only; Laravel 13 on PHP 8.6; eleven locales (`en`, `lt`, `ru`, `pl`, `lv`, `et`, `uk`, `de`, `fr`, `es`, `it`) with no RTL locale shipped (RTL only through a fixture); backend text in Laravel lang files, frontend text in vue-i18n, one source (`lang/<locale>/ui/<module>.php` exported to JSON); numbered pages for job search plus a separate cursor feed for jobs and cursor history for chat; Blade SEO pages that share their queries with the API (see D4).

## 2. Conflicts found in the dispatch table and proposed amendments

Each row names the evidence, why it blocks, and the smallest change. They are ordered by the wave in which they would first bite.

| Id | Conflict (evidence) | Proposal | Needed by |
|---|---|---|---|
| A1 | The error envelope is built by 1.2.2 (wave 3), but 14 exact-body assertions sit in test files owned by 1.3.1 to 1.3.4 (wave 4): `ApplicationTest.php:85,91,105,207`, `CandidateTest.php:166,175`, `ChatTest.php:106,164,188`, `CompanyTest.php:93,147`, `ResumeAlertTest.php:69`, `RoleAccessTest.php:52,72`, plus `Unit/EnsureUserHasRoleTest.php:35` (`test-contract.md` section 4.1). Wave 3 cannot exit with a green suite otherwise | Add exactly those lines to 1.2.2's ownership for wave 3 (mechanical edit `assertExactJson` to `assertJson` plus `code`/`status`, recipe R3). No concurrent owner exists in wave 3 | wave 3 |
| A2 | Enum casts: 1.2.2 creates `app/Enums/**` (wave 3) but the models belong to 1.3.4 (`User.php`), 1.3.1 (`JobListing.php`) and 1.3.2 (`Application.php`), all wave 4. A cast applied by one leaf breaks 18 `assertSame('<string>', $model->role/status)` sites that sit in `FactoryTest`, `ModelRelationsTest`, `DatabaseSeederTest` (1.3.5, wave 6) and `JobTest.php:289` (`test-contract.md` section 4.6), so each leaf's own full-suite gate fails | In wave 3, 1.2.2 also applies the three `$casts` entries and edits the 18 lines (recipe R5). Wave-4 leaves then own the models for everything else | wave 3 |
| A3 | Default-company creation exists twice: register (`app/Http/Controllers/Api/AuthController.php:35-41`) and job store (`app/Http/Controllers/Api/JobController.php:47-52`, with a rename branch at `:53-58`). The shared action would live in `app/Actions/Companies/**` (1.3.2) while its two callers are in 1.3.4 and 1.3.1, all in wave 4, so three leaves would need one new file at once. Pinned by `JobTest.php:195-208` and `:211` and by `AuthTest.php:41` | 1.2.2 creates `app/Actions/Companies/ProvisionEmployerCompany.php` (and its unit test) in wave 3; 1.3.1 and 1.3.4 call it; 1.3.2 adopts it for `POST /companies` | wave 3 |
| A4 | The slug helper is triplicated with different suffixes: `JobController.php:119-122` (lowercase, 5 or 6 characters), `CompanyController.php:80-83` (lowercase, 5), `AuthController.php:38` (mixed case, 5) | `app/Support/Text/Slug.php` (new directory, unowned today) created by 1.2.2; same wave-3 reason as A3 | wave 3 |
| A5 | Files that no leaf glob contains: `phpunit.xml`, `tests/TestCase.php`, `tests/Unit/ModelHelpersTest.php`, `app/Http/Controllers/Controller.php`, the legacy flat controllers `app/Http/Controllers/Api/*.php`, `app/Http/Requests/StoreJobRequest.php` and `UpdateJobRequest.php`, `app/Http/Resources/JobResource.php`, and the legacy SPA tree `resources/js/views/**`, `resources/js/components/job/**`, `tests/js/views/**`, `tests/js/components/components.test.js` (1.4.1 owns `components/**` generally, 1.4.2 to 1.4.4 own only `modules/**`). Nobody is named to delete them | 1.3.1 to 1.3.4 delete the legacy controller, request and resource files of their module (the new files replace them); 1.2.2 owns `Controller.php`; the driver owns `phpunit.xml` and `tests/TestCase.php`; each of 1.4.2 to 1.4.4 owns and deletes the legacy view, component and test files it moves (mapping in section 6); `ModelHelpersTest.php` goes to 1.3.4 | waves 3 to 8 |
| A6 | Legacy aliases: PLAN.md says the unversioned paths stay as aliases "of the same handlers" (`PLAN.md:12`), 1.2.2 owns `routes/api.php`, but the module route files `routes/api/v1/<module>.php` are written by 1.3.x after 1.2.2 has exited | 1.2.2 builds the mechanism so module route files are written once: `routes/api.php` includes the v1 module files twice, once under the `v1` prefix and name prefix, once under the legacy prefix with the deprecation middleware and a different name prefix (names must differ or `route:cache` fails at `vendor/laravel/framework/src/Illuminate/Routing/AbstractRouteCollection.php:253`; test-contract R1) | wave 3 |
| A7 | `phpunit.xml` defines only `Unit` and `Feature` (`phpunit.xml:7-14`); the dispatch table creates `tests/Architecture`, `tests/Contract`, `tests/Integration`, `tests/Performance`. A directory outside a suite never runs | Driver adds the suites (Architecture, Contract, Integration; Performance kept out of the gate suite by a group exclusion) at the start of wave 3; `php-tests.mjs:25` runs `vendor/bin/phpunit` without a suite filter, so every suite is inside the 100 percent coverage gate | wave 3 |
| A8 | `.unlazy/checks/**` and `.unlazy/bugs-*.json` are edited only by the driver (`PLAN.md:160`), yet nine edits are forced by the refactor (section 10) | Driver schedules them at the stages listed there; none of them may be postponed past the stage that makes it necessary | per stage |
| A9 | `tests/js/views/**` and `tests/js/components/components.test.js` carry the F-regression titles (`test-contract.md` section 3.2) but no leaf owns them; if the files are deleted or moved the titles vanish and `lib.mjs:111` fails the gate | The leaf that moves a view moves its tests, keeping every title in `bugs-js.json` byte-identical (R11, R13) | waves 7 to 8 |
| A10 | Stage-2 module leaves need test helpers but `tests/TestCase.php` has no owner and parallel leaves must not share it | Each module leaf adds `tests/Support/<Module>/**` (add to its glob); nobody edits `TestCase.php` | wave 4 |
| A11 | Seeders: per-module seeders (`JobsSeeder`, `CompaniesSeeder`, `AccountSeeder`, `SkillsSeeder`) are created in waves 4 and 5 but `DatabaseSeeder` (1.3.5, wave 6) is the only caller. The 100 percent statement gate (`php-tests.mjs:66`) fails for an uncalled seeder | Each module leaf covers its seeder with its own test (`$this->seed(JobsSeeder::class)`); 1.3.5 composes them and updates `DatabaseSeederTest.php:23-55` | waves 4 to 6 |
| A12 | The legacy SPA keeps working only if the alias shapes stay unchanged until Stage 4 (decision D1). Assumed in the rest of this plan | See D1 | wave 3 |

## 3. Decisions required (owner or driver)

| Id | Decision | Options | Recommendation and why |
|---|---|---|---|
| D1 | Response-shape policy between Stage 2 and Stage 4 (blocking, wave 3). The contract wants Resources, `{data}` bodies, one pagination shape and ISO dates (`PLAN.md:14`, C4, C5) and also aliases of the same handlers (`PLAN.md:12`), while the SPA is rewritten only in Stage 4 (waves 7 and 8) and reads today's shapes (`inventory.md` section 1.1) | (a) change shapes in Stage 2 and accept a broken SPA, live smoke test and live site until Stage 4; (b) keep legacy handlers and Resources untouched for the aliases and build v1 beside them (every endpoint twice until the Sunset date); (c) one serialization switch: Resources describe fields once, and a base class in `app/Http/Resources` (owned by 1.2.2) renders either the legacy shape (wrapper off, raw paginator, `created_at` relative text, composite bodies such as `{user, token}` and `{job, candidates}`) or the v1 shape depending on the route group; the legacy shape also drops the S1 leak fields that the SPA never reads (INV-RES-02 to INV-RES-06); (d) make the SPA tolerant first | (c). It keeps every existing PHP test, the three JS-visible shapes and `live-smoke.sh` valid through Stages 2 and 3 with no edits, makes v1 final from Stage 2, needs the SPA to switch once (Stage 4, typed client) and is deleted at the Sunset date. Cost: one base mechanism (1.2.2) plus a `legacy` method on the eight composite endpoints, each covered by tests. Rejected: (a) breaks G8 and the running site, (b) doubles every endpoint and every policy fix, (d) needs SPA files that no Stage-2 leaf owns |
| D2 | Token issuance. `register` and `login` both return a bearer token and write a `personal_access_tokens` row (`app/Http/Controllers/Api/AuthController.php:73`) that the SPA never reads; tests pin it (`AuthTest.php:41,53,136-137,157,222-234,258`). C40 wants web cookie auth separated from API tokens | (a) keep returning tokens everywhere; (b) legacy aliases keep returning `token`, v1 stops and a named, expiring, ability-scoped token endpoint is added; (c) remove at once | (b): the 3 tests stay green on the legacy path and the v1 contract tests assert absence; `config/sanctum.php:53` sets no expiration today (INV-SEC-02) |
| D3 | Page size. Jobs paginate 10 (`app/Http/Controllers/Api/JobController.php:32`, pinned by `JobTest.php:78-97`); the contract default is 15, maximum 50 (`PLAN.md:14`) | (a) 15 for jobs and edit the test; (b) per-resource default in `config/api.php` (jobs 10, others 15, always capped at 50) | (b): the SPA reads only `meta.current_page`, `meta.last_page` and `meta.total` (`resources/js/stores/job.js:30-33`) and the card grid is laid out for 10 |
| D4 | Blade SEO pages (public job and company pages server-rendered, sharing queries with the API). No leaf glob contains `resources/views/seo/**`, a web controller directory, or the `routes/web.php` change beyond 1.2.2's ownership; `PLAN.md` row C51 defers "SEO SSR" to the scope `frontend-ux` | (a) deferred with C51; (b) a new leaf after 1.3.5 | Build the shared Query classes in Stage 2 (they are required anyway); schedule the pages with scope `frontend-ux`. `WebRoutesTest.php:27,34` and `routes/web.php:8` need the update in test-contract R1 when the pages land |
| D5 | Gate portability for CI (leaf 1.5.5). G2, G5 and G8 depend on absolute PHP paths, `/private/tmp`, a seeded live database, network and `https://jobboard.test` (`test-contract.md` R14) | (a) CI runs `composer`/`npm` test scripts plus the new architecture suites and the `.unlazy` gates stay local; (b) port the gates | (a) now, (b) only if the owner asks; matches `PLAN.md:26` ("the committed CI uses portable commands") |
| D6 | Job states. Only `active` and `closed` exist (`app/Http/Requests/UpdateJobRequest.php:32` validates `in:active,closed`; `JobController.php:64` writes `active`). The owner's wording (publish, archive) implies more | (a) keep two states and document; (b) add `draft` and `archived` | (a) unless the owner confirms: the columns are `varchar` with a `CHECK` list, so a third state means a SQLite table rebuild with a covered `down()` (INV-ENM-04) and a real employer workflow that does not exist yet (section 9) |

## 4. Stage 0: baseline (done by earlier agents, wave 1)

What exists, with paths (RAN `ls`, sizes and contents read):

| Deliverable | Leaf | Evidence |
|---|---|---|
| Performance harness: `tools/perf/README.md`, `measure.php`, `dataset.php`, `endpoints.php`, `compare.php` | 1.1.1 | files present |
| Before numbers: `docs/perf/results-before.json`, `docs/perf/plans-before.txt`, `docs/perf/baseline-before.md`. Totals: 41 endpoint entries, 292 queries, 46 duplicate statements, 1,331,281 body bytes, seed 20261209, dataset of 1,500 jobs, 6,000 applications and 840 users | 1.1.1 | MEASURED: `docs/perf/results-before.json` (`totals`, `git.head` is `fd5eb66`) |
| Package and environment compatibility: `docs/migration/environment-compat.md` (install, skip and defer verdicts, pcov and FTS5 facts) | 1.1.2 | file present |
| `inventory.md` (134 findings: 10 S1, 50 S2, 60 S3, 14 S4), `strings-inventory.md` (427 rows), `test-contract.md`, this plan | 1.1.3 | this leaf |
| `.gitignore` for tool and OS files | 1.1.4 | state not verified by me: `git status --short` showed only the untracked `docs/` and `tools/` when I looked, so no `.gitignore` change was visible yet |
| Frontend inventory documents `frontend-inventory.md`, `frontend-routes-map.md`, `feature-gap-matrix.md` | scope `frontend-ux` | files present; not part of this scope's ledgers (`PLAN.md:166`) |

Baseline facts that later stages must not regress (details in `inventory.md` section 18): session regeneration on login, hashed passwords never serialized, no `v-html`, the open-redirect guard, escaped LIKE terms, ownership checks on foreign ids, duplicate-application and closed-job refusals, atomic register, random resume names, slug route keys, the catch-all exclusions.

Exit gate (driver, `gates/node-1.1.md` and `leaf-1.1.1` to `leaf-1.1.4` exist): the four leaf ledgers pass; the `.unlazy/backend-modernization/checks/inventory-doc.mjs` modes pass for these four documents. I ran all twelve modes (`files`, `structure`, `refs`, `cover-validate`, `cover-json`, `cover-sensitive`, `cover-unbounded`, `strings-rows`, `strings-coverage`, `test-contract`, `plan`, `negative`) against my documents (read-only, they read the baseline commit with `git archive`) and fixed what they reported; results are in my hand-back message.

## 5. Stage 1: serial foundation (leaves 1.2.1, 1.2.2, 1.2.3)

Entry gate: Stage 0 verified (1.2.1 needs 1.1.2; 1.2.2 needs 1.2.1, 1.1.1 and 1.1.3; 1.2.3 needs 1.1.2 and 1.2.1).

### 5.1 Leaf 1.2.1 (wave 2): installs and static tools

- Install exactly what `environment-compat.md` marks INSTALL on the backend: `dedoc/scramble` (dev, `:52`), `larastan/larastan` with `phpstan/phpstan` (dev, `:53`), `laravel-lang/lang` with `laravel-lang/publisher` (dev, `:57`), `nikic/php-parser` (dev, `:58`, already in the lock through psysh). Do not install the SKIP rows (`laravel/scout` `:47`, `spatie/laravel-query-builder` `:48`, `spatie/laravel-data` `:49`, `spatie/laravel-permission` `:50`, `spatie/laravel-translatable` `:51`, `laravel/telescope` `:55`, `laravel/pulse` `:56`, `pestphp/pest` `:59`, `deptrac` `:61`). `rector` (`:54`) and `phpat` (`:60`) are DEFER; creating `rector.php` without installing rector would be an unused file, so the file waits for its trigger.
- Config files: `phpstan.neon`, `phpstan-baseline.neon` (the baseline is allowed to shrink only; `checks/phpstan-baseline.max` exists), `pint.json` (INV-CTL-05: Pint reports differences in 10 files today), `config/scramble.php`.
- Exit: `composer validate`, a PHPStan run at the agreed level with the baseline, Pint clean, the existing suite unchanged, the lock only grows by the INSTALL rows. This is the only leaf allowed to touch `composer.json` and `composer.lock` before 1.5.5 edits the `scripts` block.
- The test-contract trap for installs: pcov is not loaded by default (`environment-compat.md:35,194`); `php-tests.mjs:24` passes `-d extension=pcov`, which the environment document verified as `-d extension=pcov.so`. Whether the gate's spelling loads the extension on this machine is UNVERIFIED because I did not run the gate.

### 5.2 Leaf 1.2.2 (wave 3): core infrastructure

Closes (inventory ids named for this leaf in the Fix column; the generated list is Appendix A): RES-01, RES-09, RES-10 (envelope and link labels), VAL-03, VAL-05, VAL-11, VAL-12, RUL-01, ACT-05, CTL-01, ENM-01 to ENM-03, ENM-05, PERF-03, PERF-04, HTTP-01, HTTP-02, HTTP-04 to HTTP-06, HTTP-10, I18N-01 to I18N-03, I18N-07, ERR-01 to ERR-03, ERR-05, ERR-06, SEC-03 (limiter side). RES-11 (relative-time `created_at`) is closed in Stage 4 with the client formatter, and the legacy shape keeps it under D1.

Work items, in this order (each starts with a failing test):

1. Amendments A1 to A4, A6 and A7 take effect before the first line of production code: the exact-body edits of recipe R3 and the enum edits of recipe R5 land with the code that makes them necessary.
2. Enums in `app/Enums`: `UserRole` (`seeker`, `employer`), `JobStatus` (`active`, `closed`), `ApplicationStatus` (`pending`, `reviewed`, `rejected`, `hired`, the four values allowed by the `CHECK`, INV-ENM-03), with labels from `lang/en/enums.php`. Casts applied to `User`, `JobListing`, `Application` (A2).
3. `app/Exceptions`: business exception base with a stable `code`, renderable central handler producing `{message, code, status, correlation_id, errors?}` for every non-2xx JSON response, `QueryException` mapping for unique violations (INV-ERR-08), no stack, path, SQL or class name in any API body even when `APP_DEBUG=true` (INV-ERR-01, ERR-02, HTTP-10: today `.env.example:4` ships `APP_DEBUG=true` and a 500 returns `exception`, `file`, `line` and a 41 to 50 frame trace, RAN). The English message of each legacy error stays byte-identical in `lang/en/errors.php` (R3).
4. Correlation-id middleware: reuse a valid inbound `X-Request-Id`, otherwise generate; add the id to log context and to every error body (INV-ERR-06, HTTP-06). The exception log line stops interpolating the raw exception message (INV-ERR-05; edit of `ApplicationTest.php:151`, R7, belongs to 1.3.2).
5. Locale: `config/locales.php` (11 locales, self-name, direction), `Locale` middleware (`Accept-Language`, then `users.locale` for authenticated users, fallback `en`), `Content-Language` and `Vary: Accept-Language`, migration `database/migrations/2026_12_10_01*` adding `users.locale` with a covered `down()` (R10), `lang/en/{common,errors,enums,validation,auth,pagination,passwords}.php`, `AppServiceProvider` wiring. `AuthTest.php:146` pins the `auth.failed` English text.
6. Rate limiters in `AppServiceProvider`: `api-public`, `api-auth`, `api-search`, `api-write`, `api-chat`, `api-upload`; throttled responses use the envelope with code `too_many_requests` and `Retry-After`; per e-mail plus IP for `api-auth` (INV-SEC-03). The `array` cache store of `phpunit.xml:28` needs `RateLimiter::clear` in tests.
7. ETag and conditional-request middleware for public lists, details and lookups (INV-HTTP-02): `304` with `ETag`; `Cache-Control: public, max-age` only where safe, never on authenticated or locale-dependent bodies without `Vary`.
8. Base Resource and pagination conventions in `app/Http/Resources` and `app/Support/Http`: ISO 8601 UTC dates, integer ids, enum values as strings, `per_page` default 15 and cap 50 through `config/api.php` (D3), a cursor collection, `whenLoaded`-only relations, plus the legacy/v1 serialization switch of D1.
9. Routes: `routes/api.php` loads module files from `routes/api/v1/` under `/api/v1`, and again for the deprecated unversioned paths with `Deprecation: true`, `Sunset: Wed, 30 Jun 2027 00:00:00 GMT` and `Link: </api/v1/...>; rel="successor-version"` (A6); `routes/web.php` keeps the catch-all exclusions (`routes/web.php:8`). Test: `route:cache` then `route:clear` on a copy, `X-Request-Id` on 404, deprecation headers on every alias.
10. `Model::shouldBeStrict()` outside production (lazy-loading, missing attributes, mass-assignment guard) in `AppServiceProvider::boot()` (`app/Providers/AppServiceProvider.php:20-23` is empty today). Every N+1 it exposes is a fix for the owning module in Stage 2, so enable it with `preventLazyLoading` first as an observation test and turn it fatal per module as each module lands (otherwise wave 4 leaves fail on each other's lazy loads: UNVERIFIED how many).
11. `ProvisionEmployerCompany` and `Slug` (A3, A4) with unit tests; `app/Rules/Shared` for rules used by two or more modules (the shared rules are decided by what the modules need: `ExistingSkillIds`, `HttpUrl` appear in more than one module, INV-RUL-01).
12. Security headers (`X-Content-Type-Options`, `Referrer-Policy`, `frame-ancestors` through CSP or `X-Frame-Options`, INV-HTTP-05) as a middleware appended in `bootstrap/app.php`.

Exit gate (to be written in `gates/leaf-1.2.2.md`; the file exists already): full suite green with the A1 and A2 edits; per-limiter 429 tests with `Retry-After`; an error-leak test with `APP_DEBUG=true` that finds no `trace`, `file`, `line` or class name; `X-Request-Id` and locale header tests; route cache test; the `.unlazy/checks` gates G1, G3, G4, G5 and G6 still green; no module controller changed.

### 5.3 Leaf 1.2.3 (wave 3, parallel with 1.2.2): search infrastructure

- `app/Support/Search/**` and the existing `app/Support/BooleanSearch.php`; migration `database/migrations/2026_12_10_02*` creating FTS5 virtual tables with the trigram tokenizer and triggers, with a `down()` that drops them (R10). Terms shorter than 3 characters and runtimes without FTS5 use the existing literal LIKE matching; `C#`, `C++`, `100%` keep matching (`app/Support/BooleanSearch.php:96-98` escapes LIKE wildcards today; INV-SRCH-02).
- Facts: PDO SQLite 3.45.2 has FTS5 (`environment-compat.md`); the CLI binary is a different version (INV-SRCH-05).
- Tests: the existing `tests/Unit/BooleanSearchParseTest.php` and `tests/Feature/BooleanSearchQueryTest.php` stay green (they are this leaf's); new tests cover trigram hit, short-term fallback, FTS-missing fallback (an in-memory database without the virtual table), triggers on insert, update and delete, and the boolean operators. B9 in `.unlazy/bugs-php.json` pins the boolean semantics through `CandidateTest` (1.3.3).
- Exit: statement coverage 100 percent for `app/Support/Search/**` including the fallback branch; `MigrationTest::TABLES` (`tests/Feature/MigrationTest.php:13-17`) is 1.3.5's file, so 1.2.3 asserts the virtual table in its own test and hands the `TABLES` edit to 1.3.5 (UNVERIFIED whether `Schema::hasTable` reports virtual tables; the first migration decides).

## 6. Stage 2: backend modules (leaves 1.3.1 to 1.3.4)

Entry gate: Stage 1 verified. Waves: 1.3.1, 1.3.2, 1.3.4 start together (wave 4, all need 1.2.2 and 1.2.3); 1.3.3 starts in wave 5 because candidate matching calls `JobListing::isOwnedBy` (`app/Models/JobListing.php:73-78`) and Jobs queries from 1.3.1.

Per-leaf order of work (identical for all four): (1) write failing tests first, including the module's contract tests, data-isolation tests and the SPA read-set test (`test-contract.md` section 7); (2) Policies; (3) Rules; (4) FormRequests with `authorize()`, `prepareForValidation`, `attributes()` from the module lang file and `validated()` only; (5) readonly DTOs; (6) Actions (`handle()` only, transactions, idempotence through a unique constraint plus catching the violation); (7) Queries and Filters with eager loading and column selection; (8) Resources; (9) thin controllers under `app/Http/Controllers/Api/V1/<Module>`; (10) module route file; (11) indexes in the module's reserved migration prefix; (12) delete the legacy flat files (A5). The authorization check must still run before validation and model lookup (`RoleAccessTest.php:22-33`, `test-contract.md` section 4.7).

| Leaf | Module scope | Key inventory ids (full list in Appendix A) | Legacy tests it owns and must keep green | Traps |
|---|---|---|---|---|
| 1.3.1 | Jobs, lookups (categories, job types), `JobStatus`, job filters, cursor job feed | VAL-02 (S1, `?search[]=x` is a 500), HTTP-03, PERF-01, RES-12 to RES-14, ENM-02, QRY-02, QRY-03, SEC-04 and SEC-06 (job part) | `JobTest`, `JobRequestsTest`, `JobListingScopesTest`, `LookupTest`, `Unit/JobResourceTest` | page size D3; `created_at` `ago` and `JobResourceTest.php:51-65` (D1 legacy shape); id-addressed `PUT /api/jobs/{id}` (`RoleAccessTest.php:31`) and slug-addressed `GET /api/jobs/{slug}`; company rename `JobTest.php:195-208`; B3 DTO must not forward `company_name`/`skills` |
| 1.3.2 | Companies, applications, resumes, mail | RES-04 (S1, 439 KB employer applications), RES-05, RES-07, RES-08, SEC-01 (S1, public resume), SEC-08, ERR-04, ERR-08, I18N-04, HTTP-08, IDX-02, ACT-03, ACT-08 | `CompanyTest`, `ApplicationTest`, `JobAppliedMailTest` | R6 (private disk and authorized download), R7 and R8 (mail log, queue, locale), `FactoryTest.php:71` keeps the `resumes/` prefix, `config/filesystems.php` is this leaf's (the `local` disk already registers `storage.local` routes, INV-SEC-14), migration of the existing files under `storage/app/public/resumes` (4 at my last listing), `live-smoke.sh:69` (driver) |
| 1.3.3 | Candidates, skills, resume alerts | RES-03 (S1, candidate rows expose e-mail), PERF-03 (28-query job store, 22-query profile skills: MEASURED), PERF-07, VAL-09, ACT-07, ACT-09, SEC-11 | `CandidateTest`, `ResumeAlertTest`, `SkillAndProfileTest` | boolean search semantics (B9, B10) through 1.2.3; `assertExactJsonStructure` at `CandidateTest.php:192`; skills sync single batch rule (`ExistingSkillIds`); alert notifications are not built (section 9) |
| 1.3.4 | Account (register, login, logout, user, profile), messages (chat) | RES-02 (S1, whole `User` serialized), RES-06 (S1, conversations embed both users), SEC-02, SEC-03 (S1), SEC-05, VAL-08, HTTP-03 (cursor chat), PERF-06, QRY-04, I18N-03 (user locale), ENM-01 | `AuthTest`, `ChatTest`, `RoleAccessTest`, `Unit/EnsureUserHasRoleTest`, `Unit/ModelHelpersTest` | D2 token policy; B5 and B6 (session login and regenerate); B7 (`skills` and `company` top-level on `/api/user`, `live-smoke.sh:45`); `ApplicationBootTest.php:21-22` pins the `role` alias and the `role:employer` middleware string (the middleware stays; policies are added in front of data access, not instead of the role gate); the cursor chat history replaces an unbounded `->get()` (INV-HTTP-03) |

Exit gate per leaf (the ledger files for these leaves do not exist yet): its own tests and the full suite green; 100 percent method and statement coverage of its new classes (`php-tests.mjs:54-66`); every new Request, Policy, Action and Resource has a test (C12); no module file of another leaf touched (ownership list in `PLAN.md`); data-isolation tests; the module's endpoints in `tools/perf/endpoints.php` are owned by 1.3.5, so the module leaf reports its query counts from `tools/perf/measure.php --filter` instead of editing it; `routes.mjs` (G4) green; the legacy suite (the existing `tests/Feature/*Test.php` files at their baseline assertions except the listed deliberate edits) green on the legacy aliases.

Node exit (1.3, after Stage 3): see section 7.

## 7. Stage 3: serial integration (leaf 1.3.5, wave 6)

Entry gate: 1.3.1 to 1.3.4 verified.

- Indexes and uniques from INV-IDX-01 to IDX-06 using `EXPLAIN QUERY PLAN` before and after (plans in `docs/perf/plans-before.txt`, new `docs/perf/plans-after.txt`); unique constraints only with a data-clean-up step because the live database must be checked for duplicates first (INV-IDX-02); `MigrationTest::TABLES` and column assertions updated (`tests/Feature/MigrationTest.php:13-17,30-32`, R10).
- Caching: lookups, skills and counts through `app/Support/Cache/**` with bounded TTL and invalidation on write, keyed by locale where the body is translated (INV-HTTP-07: `.env.example:41` defaults to the `database` cache store, so a cache hit is itself a SQLite query).
- Queued mail and the failure path (INV-HTTP-08, ERR-04): a queue worker is not part of the app, so the plan must keep the app working with `QUEUE_CONNECTION=sync` (document the limit; C27).
- `DatabaseSeeder` composes the per-module seeders; `DatabaseSeederTest.php:23-55` counts are updated deliberately together with any seeding change (A11); the perf dataset stays in `tools/perf/dataset.php` (MEASURED baseline uses it).
- After-measurements: `php tools/perf/measure.php --label=after --out=docs/perf/results-after.json --explain --api=v1` (fill `path_v1` in `tools/perf/endpoints.php` first, as its README says), then `tools/perf/compare.php`; `docs/perf/after-summary.md`. Acceptance proposed for the driver to ratify: no endpoint has more queries or more duplicate statements than in `results-before.json`; the 46 duplicate statements trend to zero, starting with the write paths of INV-PERF-03 (14 duplicates each in profile skills, job create and job update) and the apply path of INV-PERF-05; the four oversized bodies (companies.show 131 KB, conversations.show 234 KB, employer.applications 439 KB, seeker.applications 200 KB, all MEASURED in `results-before.json`) and the jobs list payload (16.5 KB, INV-RES-13) shrink; wall times are reported but not gated (they vary between runs per `baseline-before.md`).
- Integration tests (`tests/Integration/**`, `tests/Performance/**`): cross-module flows (register, post a job, apply with a resume, employer downloads it, chat) and query-count budgets on a small fixture (`test-contract.md` section 7).
- Node 1.3 exit (the driver): `.unlazy/checks/php-tests.mjs`, `routes.mjs`, `structure.mjs`, `hygiene.mjs` green on the final shapes; `live-smoke.sh` green after the driver edits in section 10; independent reviewer pass for the security rows (C37 to C41) as `PLAN.md:29` prescribes.

## 8. Stage 4: frontend foundation and views (leaves 1.4.1 to 1.4.4)

Scope boundary (`PLAN.md:7`): only what the backend program asks of the SPA (vue-i18n with lazy locale modules and the locale in API requests, one typed API client with TanStack Query, Pinia for client state, debounce and cancellation, lazy routes, frontend tooling and checks). The design-system program (reka-ui, icon set, new pages, Storybook, PWA, SEO rendering) is scope `frontend-ux`, row C51; its package verdicts in `environment-compat.md` (`:102-124`) are not installed by this scope unless the driver amends this.

### 8.1 Leaf 1.4.1 (wave 7): serial foundation

- Order of changes that keeps the old gates meaningful (test-contract G3, G6, R13): (1) widen the gates to `ts` (`vitest.config.js:16,25`, `js-tests.mjs:27`, `hygiene.mjs:24`, `source-hygiene.test.js:19`; driver edits the `.unlazy` ones) before the first `.ts` file; (2) port the five hygiene rules to ESLint; (3) then add TypeScript (`typescript ~6.0.3`, `vue-tsc`, `@vue/tsconfig`, `@types/node`: `environment-compat.md:71-74`).
- Typed API client in `resources/js/api/**` (one axios instance; `baseURL` moves from `/api` to `/api/v1`; `api.test.js:17,39` edited deliberately; no default `Content-Type`; abort and dedupe; central error mapping from `{message, code, status, correlation_id, errors}`; locale header from the i18n layer), TanStack Query for server state (`:77`), Zod schemas for responses (`:78`), an in-house form composable (vee-validate SKIP, `:79`).
- vue-i18n 11 (`:75`) with per-module lazy JSON from `resources/js/locales/<locale>/<module>.json`, exported by `php artisan i18n:export` (`app/Console/Commands/I18n/**`, `app/Support/I18n/**`; `:` placeholders to `{}` and plural order preserved, test-proven for ru, uk, pl, lt and lv). Locale detection (profile, then `navigator.language`, then `en`) with a manual override stored in the profile, not in `localStorage` (test-contract R13: `tests/js/source-hygiene.test.js:28`).
- `tests/js/helpers.js:36-47` `mountPage` installs the real i18n plugin with the English messages (all 113 mounts use it); `lang/en/ui/*.php` values byte-identical to today's literals (299 distinct keys in `strings-inventory.md`), except the deliberate plural fix `1 Matched Skills` at `tests/js/views/employer-views.test.js:224` (R13).
- Tooling: ESLint 10 with `@intlify/eslint-plugin-vue-i18n` (`no-raw-text`), Prettier, Stylelint (`:80-89`), knip; scripts are added to `package.json` by 1.4.1, and 1.5.5 later edits only the `scripts` block. `package.json` and `package-lock.json` belong only to 1.4.1 (`PLAN.md:25`). `resources/js/app.js`, `App.vue`, `vite.config.js` and `vitest.config.js` keep their file names or the driver edits `structure.mjs:10-16` and `build.mjs:14-15` in the same commit (G1, G7).
- Shared components stay in `resources/js/components/**` (1.4.1): `SkillPicker.vue`, `StatusBadge.vue`, `layout/Footer.vue`, the layout and navigation. `components/job/**` moves to 1.4.2 (A5).
- Intl formatting for dates, numbers and relative time in `resources/js/utils`; `document.title` per route and `<html lang dir>` (INV-I18N-05, I18N-08, I18N-09); RTL infrastructure (logical Tailwind utilities, direction from `config/locales.php`) proven by a fixture locale only.
- Exit: `vue-tsc`, ESLint, Prettier check, Stylelint, knip, Vitest with 100 percent function coverage including `.ts`, all 24 F titles present (`bugs-js.json`), `mountPage` i18n installed, `build.mjs` green with no warning (the driver runs it), the manifest check intact.

### 8.2 Leaves 1.4.2, 1.4.3, 1.4.4 (wave 8, parallel, English keys only)

| Leaf | Module directories | Legacy files it moves and deletes (A5, A9) | F titles whose tests move with them | New `lang/en/ui` files |
|---|---|---|---|---|
| 1.4.2 | `resources/js/modules/jobs/**`, `modules/static/**` | `views/HomeView.vue`, `AboutView.vue`, `ContactView.vue`, `NotFoundView.vue`, `views/Jobs/JobIndex.vue`, `JobShow.vue`, `JobCreate.vue`, `components/job/JobCard.vue`, `JobFilters.vue`, `stores/job.js` | F1, F14, F16, F17, F20 (the JobCard and JobFilters tests move out of `tests/js/components/components.test.js`) | `jobs.php`, `home.php`, `static.php` |
| 1.4.3 | `modules/employer/**`, `modules/chat/**` | `views/Employer/*.vue` (dashboard, candidate search, candidate match, resume alerts), `views/ChatView.vue` | F2, F3 (the candidate-search title in `employer-views.test.js`), F4, F10 (the three dashboard and alert titles), F18, F19, F21, F22 | `employer.php`, `chat.php` |
| 1.4.4 | `modules/auth/**`, `modules/profile/**` | `views/Auth/LoginView.vue`, `RegisterView.vue`, `views/Seeker/Profile.vue` | F5, F6 and F7 (their `auth-views.test.js` titles), F9 | `auth.php`, `profile.php` |

Titles whose tests stay with leaf 1.4.1 because it owns the files they live in: F3 and F11 (`source-hygiene.test.js`), F6 (`router.test.js`), F7 (`stores/auth.test.js`), F8 and F15 (`components/SkillPicker.test.js`), F10 (the `StatusBadge` title in `components/components.test.js`), F12 (`services/api.test.js`), F13 (`router.test.js`), F23 and F24 (`App.test.js`). Rules for the three leaves: no file outside their globs; the resume link of `views/Employer/EmployerDashboard.vue:130` changes to the authorized download in the same release as the API (1.4.3, test-contract R6); the dead "Forgot password?" link (`resources/js/views/Auth/LoginView.vue:64`), the "Start a 14 day free trial" copy (`LoginView.vue:80`) and the console-only contact form (`resources/js/views/ContactView.vue:14`) are not features and must not gain fake behaviour; they are either removed, kept as static text with a translated key, or left as documented placeholders (section 9). Structural DOM tests (`tests/js/App.test.js:11-17` and the F22 to F24 titles) keep their titles and are rewritten when markup changes (R13).

Exit gate per leaf: no raw text in its modules (the i18n lint rule), keys in `lang/en/ui/<module>.php` exported without drift, all its F titles present and passing, 100 percent function coverage of its files, no `localStorage`/`Authorization`/`Bearer` literal in `.js|.vue|.ts`.

## 9. Features named in the owner program that are not applicable (not built, nothing is invented)

For each item the evidence is a command or path that anyone can re-run at the baseline. PLAN row C50 requires exactly this: documented as not applicable with evidence, not invented. Plans for the surrounding structure (tables, columns, keys) are made only where a column already exists.

Notifications feed:
- No notification classes, events or listeners exist. RAN `ls app` shows only `Http`, `Mail`, `Models`, `Providers`, `Support`; `grep -rn -i "Notification" app` finds only the framework trait on the user model (`app/Models/User.php:10,16`); there is no `database/migrations/*notifications*` and no route mentions notifications (`grep -n -i "notif" routes/*.php` is empty).
- Resume alerts are stored and listed (`routes/api.php` alert routes, `app/Http/Controllers/Api/ResumeAlertController.php`) but nothing ever matches a new job against them: `ResumeAlert` is referenced only by its model, its controller and the `User` relation (`app/Models/User.php:79`). The README promises alert notifications (`README.md:19-20`; INV-ARC-05), which is a documentation fix in 1.6.1, not a feature to build here.
- The `messages.read_at` column exists (`database/migrations/2026_02_16_103000_create_chat_tables.php:26`) but no code, resource or SPA file reads or writes it (`grep -rn read_at app resources/js` finds nothing outside the migration and `tests/Feature/MigrationTest.php:36`): there are no unread counts (INV-IDX-05).

Import and export endpoints:
- No import or export route, controller, job or file exists: `grep -n -i "import\|export" routes/*.php` is empty and `find app database -iname '*import*' -o -iname '*export*'` is empty (RAN). The only "export" in this plan is the new `php artisan i18n:export` command for translation files, which is a build tool and not an endpoint.
- CV parsing is also absent: `grep -rn -i "parse\|ocr" app` finds only `app/Support/BooleanSearch.php` (a search-query parser); an uploaded resume is stored as an opaque file (`app/Http/Controllers/Api/ApplicationController.php:75`).

Push notifications, real-time and broadcasting:
- No push, web-push, websocket or Echo code exists: `grep -rn -i "pusher\|reverb\|websocket\|Echo\|EventSource\|setInterval" resources/js app config package.json composer.json` is empty (RAN), `config/` has no `broadcasting.php`, and the chat is request and response only (`app/Http/Controllers/Api/ChatController.php`). The `BROADCAST_CONNECTION=log` line in `.env.example:37` is the framework scaffold. Real-time chat is therefore not built; the cursor history of this plan is polling-free pagination, not live updates.

Other owner-mentioned capabilities the baseline lacks (each with its evidence):
- Password reset and e-mail verification: the `password_reset_tokens` table and `users.email_verified_at` column exist only from the default migration (`database/migrations/0001_01_01_000000_create_users_table.php:18,25`), the `User` model does not implement `MustVerifyEmail`, there is no route for either, and the "Forgot password?" link is `href="#"` (`resources/js/views/Auth/LoginView.vue:64`).
- Contact backend: no route or controller for contact (`grep -rn -i contact routes app` is empty); the form only calls `console.log` (`resources/js/views/ContactView.vue:14`) (INV-SEC-12).
- Logo upload: `companies.logo` is a URL string validated as `nullable|url|max:255` (`app/Http/Controllers/Api/CompanyController.php:76`); no upload handling exists; the home page logos are hotlinked avatars (`resources/js/views/HomeView.vue:14-18`).
- Admin role and admin Resource variants: the `role` column is a `CHECK` of `seeker` and `employer` only (`database/migrations/0001_01_01_000000_create_users_table.php:20`; INV-RES-15).
- Application status workflow: the only writer of `applications.status` is the apply action, which writes `pending` (`app/Http/Controllers/Api/ApplicationController.php:77`); there is no endpoint that moves an application to `reviewed`, `rejected` or `hired` (INV-ENM-03).
- Employer verification: no `verified` column or flag exists (`grep -rn -i "verified_at\|is_verified" app database` finds only `email_verified_at`) (INV-SEC-05).
- Priorities, structured phone, address, geolocation and salary fields and their Rules: `salary_range` is a free string (`database/migrations/2026_01_28_095237_create_job_board_tables.php:47`); the migrations contain no phone, address, latitude, longitude or currency column (`grep -rn -i "phone\|address\|latitude\|longitude\|currency" database/migrations` finds only the session `ip_address` column). The `phone`, `address`, `geo` and `salary` Rules in the owner's list therefore have no field to validate (INV-RUL-01).
- Company edit UI and job edit and delete UI: the API exists (`PUT /companies/{id}`, `PUT` and `DELETE /jobs/{id}`), but the SPA calls only `api.delete('/alerts/...')` for mutations of that kind (`resources/js/views/Employer/ResumeAlerts.vue:47`; `grep -rn "api.put\|api.delete" resources/js` finds that one call). Building those screens belongs to scope `frontend-ux`.
- Draft and archive job states: only `active` and `closed` exist (D6).

## 10. Edits to `.unlazy/checks/**`, `bugs-*.json` and `phpunit.xml` (driver only)

| When | File and line | Edit | Reason |
|---|---|---|---|
| Wave 3 start | `phpunit.xml:7-14` | add Architecture, Contract, Integration suites (Performance excluded from the gate run) | A7 |
| After 1.3.1 moves the first controller | `.unlazy/checks/routes.mjs:11` | point the control at a class that exists after the move | the control becomes vacuous (G4) |
| 1.3.2 exit | `.unlazy/checks/live-smoke.sh:69` | replace the public `/storage/$RESUME` 200 check with an authenticated download plus an anonymous refusal | R6 |
| Before the first `.ts` file | `.unlazy/checks/hygiene.mjs:24`, `.unlazy/checks/js-tests.mjs:27`, `vitest.config.js:16,25`, `tests/js/source-hygiene.test.js:19` | widen `.js\|.vue` to include `.ts` | G3, G6 |
| 1.4.1 exit | `.unlazy/checks/structure.mjs:10-16`, `build.mjs:14-15` | only if an entry file is renamed | G1, G7 |
| Whenever a regression test is renamed | `.unlazy/bugs-php.json`, `.unlazy/bugs-js.json` | edit the title in the same commit | R11 |
| When v1 shapes are asserted by the live smoke test | `live-smoke.sh:21-26,45,50-55,61` | switch to v1 paths and shapes after Stage 4 (before that the legacy aliases keep them valid under D1) | G8 |
| 1.5.5 | `.unlazy/checks/lib.mjs:9-10,56`, `live-smoke.sh:7` | only if the owner asks for portable gates (D5) | R14 |
| Stage 6 | `.unlazy/bugs-*.json` `summary` text | only if a bug description is no longer true after a rewrite | R13 |

## 11. Stage 5: parallel finish (leaves 1.5.1 to 1.5.5)

Entry gate: 1.5.1 to 1.5.3 need 1.4.2, 1.4.3 and 1.4.4; 1.5.5 needs the same three; 1.5.4 needs 1.5.1 to 1.5.3.

### 11.1 Translations, wave 9 (three mechanical leaves, disjoint globs)

- 1.5.1: `lt`, `lv`, `et`; 1.5.2: `ru`, `uk`, `pl`; 1.5.3: `de`, `fr`, `es`, `it`. Each translates `lang/<locale>/**` (framework files come from `laravel-lang/lang`, `environment-compat.md:57`) and `resources/js/locales/<locale>/**`. Technical identifiers, enum values, route names, codes, slugs and placeholders stay untranslated. All translations are machine output flagged for native review in the docs (C49).
- Plurals: use the locale's real plural categories, never a hand-written count. The tests derive the categories from `Intl.PluralRules` for the locale (`new Intl.PluralRules(locale).resolvedOptions().pluralCategories`) and assert that each translated plural message supplies every category; Slavic and Baltic locales (`ru`, `uk`, `pl`, `lt`, `lv`) need more forms than `one` and `other`, so the count-dependent strings are the ones in INV-I18N-06 and `strings-inventory.md` section 7. Laravel `trans_choice` and vue-i18n plural ordering must match (a shared test with the same fixtures on both sides).
- Lookups (categories, job types) and enum labels are translated by `slug` and enum value (the slugs are unique at `database/migrations/2026_01_28_095237_create_job_board_tables.php:27,34`), never by display name.
- RTL: no RTL locale ships (C49). A fixture pseudo-locale with `direction = rtl` in a test config proves that `<html dir>` flips and that no physical left or right Tailwind utility remains in the new modules.
- Exit per leaf: key parity with `en` for its locales (missing, extra, duplicate and out-of-sync keys fail), placeholders preserved, no empty value, plural categories complete.

### 11.2 Leaf 1.5.5 (wave 9): GitHub Actions and E2E

- `.github/workflows/**` on macOS, Linux and Windows: `composer install`, PHP tests (no absolute paths), `npm ci`, type check, lint, Vitest, build. pcov or Xdebug must be enabled in the CI job for the coverage rule, or CI reports tests without the 100 percent gate (D5).
- Playwright (`@playwright/test`, `@axe-core/playwright`, `environment-compat.md:91-92`) with `playwright.config.*` and `tests/e2e/**`: login, search jobs, apply with a resume, employer downloads it, language switch, keyboard navigation and axe checks. No second `package.json` (G1, `structure.mjs:19`). The scripts blocks of `composer.json` and `package.json` are the only parts of those files this leaf edits (`PLAN.md:160`).
- Exit: the workflow runs locally through `act` or by syntax check (UNVERIFIED whether `act` is installed); the real run happens when the driver pushes `refactor/laravel-audit` and reports the result.

### 11.3 Leaf 1.5.4 (wave 10): architecture and i18n checks

- `tests/Architecture/**` (plain PHPUnit over `nikic/php-parser`, `environment-compat.md:58`), `tests/Contract/**`, `tests/Feature/Contract/**`, `tests/js/architecture/**`, `tools/checks/**`.
- PHP rules: API controllers do not touch models or the query builder, no inline `validate(` or `response()->json(['message'` in controllers, Resources hold no queries or business logic, no `$guarded = []`, no `DB::raw` with variables, Actions have no HTTP types, no module cycles, private disk only for documents, no hard-coded user text in PHP or Blade (C29), no unused classes. JS rules: no `v-html`, no axios import outside the API client, no `localStorage` token, no `Authorization` literal, no raw text in templates.
- i18n checks (C34): missing, unused, duplicate and out-of-sync keys across the 11 locales, `lang` to JSON export drift, no sentence keys, no dynamic keys that cannot be verified.
- Contract tests: v1 parity with the legacy aliases (`test-contract.md` R1), the SPA read-set test, the data-isolation suite, the rate-limit categories, locale negotiation.
- Exit: all architecture suites green; each rule has a positive control (a fixture that fails), mirroring `.unlazy/checks/hygiene.mjs:19-22`.

## 12. Stage 6: docs and final report (leaf 1.6.1, wave 11)

- `README.md` rewritten to match what exists (remove the alert-notification promise, `README.md:19-20`; document the local gates, the private disk, locales, the cursor feed), `AGENTS.md` with the module layout and the rules in section 11.3, `docs/architecture/**`, `docs/api/**` including `docs/api/migration-v1.md` listing every breaking shape change and the Sunset date (`Wed, 30 Jun 2027 00:00:00 GMT`), OpenAPI generated by Scramble (installed in 1.2.1), `docs/reports/**` with the final report: changed files, fixed problems per inventory id, packages installed and skipped, test results, measured before and after numbers from `tools/perf/compare.php`, the machine-translation notice, the push result of `refactor/laravel-audit`.
- This file's status: 1.6.1 updates `docs/migration/plan.md` with the outcome of each stage; the finding status is closed by inventory id.
- Exit: every severity S1 id in `inventory.md` section 17 (10 ids) is closed with a test or documented as accepted with the owner's decision; every `INV` id has a status; documents contain no absolute local path (`PLAN.md:27`).

## 13. Single owners for shared hotspots

| File or area | Owner | Rule |
|---|---|---|
| `app/Models/User.php` | 1.3.4 (cast applied by 1.2.2 under A2) | `locale` column from 1.2.2's migration |
| `app/Models/JobListing.php` | 1.3.1 | `isOwnedBy` (`:73-78`) is the cross-module ownership primitive; moves to `JobListingPolicy`, the method stays only if a policy calls it |
| `app/Models/Application.php`, `Company.php` | 1.3.2 | |
| `app/Models/Skill.php`, `ResumeAlert.php` | 1.3.3 | |
| `app/Models/Conversation.php`, `Message.php` | 1.3.4 | `$touches` removal (INV-QRY-04) |
| `app/Http/Resources/JobResource.php` (legacy) | 1.3.1 deletes after the new Jobs resource | `Unit/JobResourceTest.php` is 1.3.1's |
| `app/Http/Controllers/Controller.php` | 1.2.2 | A5 |
| `app/Providers/AppServiceProvider.php` | 1.2.2 | limiters, strictness, locale wiring; modules request additions through the driver |
| `bootstrap/app.php`, `routes/api.php`, `routes/web.php` | 1.2.2 | modules own only their `routes/api/v1/<module>.php` |
| `database/seeders/DatabaseSeeder.php` | 1.3.5 | A11 |
| `config/filesystems.php` | 1.3.2 | private disk |
| `config/cache.php`, `config/queue.php` | 1.3.5 | |
| `config/locales.php`, `config/api.php` | 1.2.2 | |
| `lang/en/{common,errors,enums,validation,auth,pagination,passwords}.php` | 1.2.2 | modules own `lang/en/<module>.php`; UI text in `lang/en/ui/<module>.php` |
| `tests/TestCase.php`, `phpunit.xml`, `.unlazy/**`, `bugs-*.json` | driver | A5, A7, A8 |
| `tests/js/helpers.js`, `tests/js/setup.js`, `vitest.config.js`, `package.json` | 1.4.1 | |
| `tests/js/views/**` legacy | 1.4.2 to 1.4.4 by module | A9 |

## 14. Cross-module dependencies

| Dependency | Producer | Consumers | How it is satisfied |
|---|---|---|---|
| Job ownership (`JobListing::isOwnedBy`, `app/Models/JobListing.php:73-78`) | 1.3.1 | candidates (1.3.3), chat (1.3.4), applications (1.3.2) | `JobListingPolicy` in 1.3.1; 1.3.3 starts only after 1.3.1 is verified; 1.3.2 and 1.3.4 use the policy through the Gate, not the model |
| Default employer company | `ProvisionEmployerCompany` (1.2.2) | register (1.3.4), job store (1.3.1), company create (1.3.2) | A3 |
| Slug generation | `Slug` (1.2.2) | jobs, companies, account | A4 |
| Skill ids existence rule and sync | `ExistingSkillIds` (shared rule, 1.2.2 or 1.3.3, see INV-PERF-03) | job form (1.3.1), profile (1.3.3) | one batch query, one `sync`; the module that needs it first moves it to `app/Rules/Shared` through 1.2.2 |
| Search | `app/Support/Search` and `BooleanSearch` (1.2.3) | jobs, candidates, skills, companies | the same trigram and fallback behaviour; query classes in each module |
| Error envelope, locale, limiters, pagination | 1.2.2 | every module and the SPA client | amendments A1 to A4, D1, D3 |
| Resume storage | `app/Services/Resumes/**` (1.3.2) | applications, employer download (1.4.3) | R6 |
| Frontend contracts | v1 Resources (1.3.x) | typed client and Zod schemas (1.4.1), modules (1.4.2 to 1.4.4) | the SPA read-set test fixes the field names before Stage 4 |

## 15. Entry and exit gates per stage

| Stage | Entry | Exit (all must hold; the driver verifies) |
|---|---|---|
| Stage 0 | none | leaf ledgers 1.1.1 to 1.1.4; `inventory-doc.mjs` modes for this leaf (section 4) |
| Stage 1 | Stage 0 verified | 1.2.x ledgers; full PHP suite green with A1 and A2 edits; G1, G3, G4, G5 green; route cache test; error-leak, limiter, locale, deprecation-header tests; FTS5 tests with fallback; Pint and PHPStan at the baseline; `composer.lock` changed only by 1.2.1 |
| Stage 2 | Stage 1 verified | per leaf: section 6 exit gate; for the stage: all four modules verified, legacy suite unchanged except listed edits, `live-smoke.sh` valid on the legacy aliases (D1), no S1 id of the stage left open |
| Stage 3 | Stage 2 verified | EXPLAIN plans before and after, `results-after.json` compared, `MigrationTest` and `DatabaseSeederTest` updated, caching and queue tests, independent security review of C37 to C41 |
| Stage 4 | Stage 3 verified | typed client and i18n in place, all F titles present, 100 percent function coverage including `.ts`, `vue-tsc`, ESLint, Stylelint, knip clean, `build.mjs` green with no warning, `live-smoke.sh` switched to v1 |
| Stage 5 | Stage 4 verified | 11 locales at key parity, plural tests per locale, architecture and i18n checks green with controls, CI workflow present, Playwright and axe specs present |
| Stage 6 | Stage 5 verified | docs complete, final report with before and after numbers, `refactor/laravel-audit` pushed by the driver and the Actions result reported |

Gates that I did not execute: all `.unlazy/checks` scripts and both test suites; therefore no claim here says they pass today.

## 16. Risks and how the plan reduces them

| Risk | Evidence | Mitigation |
|---|---|---|
| Parallel leaves collide in a shared file | A2 to A5, A10 | single owners (section 13), amendments before wave 4 |
| 100 percent statement coverage blocks defensive code | `php-tests.mjs:66`, R9 | no driver-conditional code; every branch has a test; fallbacks are real, tested paths |
| The SPA and the API change shape at different times | D1 | one serialization switch; SPA moves once in Stage 4 |
| Coverage and hygiene silently stop covering `.ts` | `js-tests.mjs:27`, `hygiene.mjs:24`, `vitest.config.js:16,25` | widen gates before the first `.ts` file (section 10) |
| Unique indexes meet duplicate rows in the live database | INV-IDX-02 | data check first, clean-up migration with a covered `down()`, business exception for the race |
| SQLite cannot alter a `CHECK` | INV-ENM-04 | no new enum case without a rebuild migration (D6) |
| Resume files on the public disk and the `public/storage` symlink with an absolute capital-`EnvKit` target | INV-SEC-01 (RAN `readlink public/storage`) | migrate files to `private`, keep the old URL answering until the SPA switches, remove the link only after |
| FTS5 missing in a runtime | `environment-compat.md` | LIKE fallback is mandatory and tested |
| Machine translation errors | C49 | flagged for native review; key parity and placeholder checks automated |
| Gates bound to this machine | R14 | D5 |
| Token removal breaks external clients | D2 | legacy alias keeps the token during the deprecation window |
| Live site served from the working tree during the refactor | EnvKit serves the project directory (`live-smoke.sh:6`) | each stage commit keeps the site working (D1); `build.mjs` and the live smoke test are run by the driver only |

## Appendix A. Inventory rows by target leaf (generated from the Fix column of `inventory.md`)

Generated by parsing every `INV-` row with the same table parser as the oracle and reading the leaf ids and stage words in the Fix cell; a row naming several leaves appears under each. Rows whose Fix names only the node `1.3` are the validation rows that all four module leaves share.

| Target | Rows | Inventory ids (severity in brackets) |
|---|---|---|
| 1.2.2 | 33 | RES-01 [S2], RES-03 [S1], RES-09 [S2], RES-10 [S3], VAL-03 [S2], VAL-05 [S2], VAL-11 [S3], VAL-12 [S3], RUL-01 [S3], ACT-05 [S3], CTL-01 [S2], ENM-01 [S2], ENM-02 [S2], ENM-03 [S2], ENM-05 [S4], PERF-03 [S2], PERF-04 [S3], HTTP-01 [S1], HTTP-02 [S2], HTTP-04 [S3], HTTP-05 [S3], HTTP-06 [S3], HTTP-10 [S3], I18N-01 [S2], I18N-02 [S2], I18N-03 [S2], I18N-07 [S3], ERR-01 [S1], ERR-02 [S2], ERR-03 [S2], ERR-05 [S3], ERR-06 [S3], SEC-03 [S1] |
| 1.2.3 | 7 | VAL-04 [S2], QRY-01 [S3], PERF-07 [S3], SRCH-01 [S2], SRCH-02 [S2], SRCH-03 [S3], SRCH-04 [S3] |
| 1.3 | 2 | VAL-01 [S2], VAL-04 [S2] |
| 1.3.1 | 27 | RES-12 [S3], RES-13 [S3], RES-14 [S4], RES-15 [S4], VAL-02 [S1], VAL-03 [S2], VAL-07 [S2], VAL-12 [S3], RUL-01 [S3], ACT-02 [S2], ACT-06 [S3], ACT-10 [S2], CTL-02 [S3], CTL-03 [S2], CTL-04 [S3], CTL-06 [S3], ENM-02 [S2], ENM-04 [S3], ENM-06 [S4], QRY-02 [S3], QRY-03 [S3], PERF-01 [S2], PERF-08 [S3], PERF-10 [S3], HTTP-03 [S2], SEC-04 [S2], SEC-06 [S2] |
| 1.3.2 | 35 | RES-04 [S1], RES-05 [S2], RES-07 [S2], RES-08 [S2], RES-15 [S4], VAL-03 [S2], VAL-06 [S2], VAL-10 [S3], VAL-12 [S3], RUL-01 [S3], ACT-03 [S2], ACT-06 [S3], ACT-08 [S3], ACT-10 [S2], CTL-02 [S3], CTL-03 [S2], CTL-04 [S3], ENM-03 [S2], QRY-03 [S3], PERF-01 [S2], PERF-02 [S2], PERF-05 [S3], PERF-08 [S3], IDX-02 [S2], HTTP-08 [S3], I18N-04 [S2], ERR-04 [S2], ERR-08 [S2], SEC-01 [S1], SEC-04 [S2], SEC-06 [S2], SEC-07 [S2], SEC-08 [S3], SEC-14 [S4], FE-05 [S2] |
| 1.3.3 | 19 | RES-03 [S1], RES-15 [S4], VAL-03 [S2], VAL-09 [S3], VAL-12 [S3], RUL-01 [S3], ACT-06 [S3], ACT-07 [S3], ACT-09 [S3], CTL-02 [S3], CTL-03 [S2], CTL-04 [S3], QRY-03 [S3], PERF-03 [S2], PERF-07 [S3], PERF-08 [S3], SEC-04 [S2], SEC-06 [S2], SEC-11 [S3] |
| 1.3.4 | 30 | RES-02 [S1], RES-06 [S1], RES-15 [S4], VAL-03 [S2], VAL-08 [S2], VAL-12 [S3], RUL-01 [S3], RUL-02 [S4], ACT-01 [S2], ACT-04 [S2], ACT-06 [S3], ACT-11 [S3], CTL-02 [S3], CTL-03 [S2], CTL-04 [S3], ENM-01 [S2], QRY-03 [S3], QRY-04 [S3], PERF-01 [S2], PERF-06 [S3], PERF-08 [S3], PERF-10 [S3], HTTP-03 [S2], I18N-03 [S2], ERR-08 [S2], SEC-02 [S1], SEC-03 [S1], SEC-04 [S2], SEC-05 [S2], SEC-06 [S2] |
| 1.3.5 | 12 | RES-14 [S4], PERF-04 [S3], PERF-05 [S3], PERF-08 [S3], IDX-01 [S2], IDX-02 [S2], IDX-03 [S3], IDX-04 [S3], IDX-06 [S4], HTTP-07 [S3], HTTP-08 [S3], ERR-04 [S2] |
| 1.4.1 | 9 | ENM-06 [S4], I18N-02 [S2], I18N-03 [S2], I18N-06 [S3], I18N-07 [S3], I18N-09 [S3], FE-03 [S3], FE-07 [S4], FE-08 [S3] |
| 1.4.2 | 1 | SEC-12 [S3] |
| 1.4.3 | 2 | SEC-01 [S1], FE-05 [S2] |
| 1.5.1 | 1 | I18N-06 [S3] |
| 1.5.2 | 1 | I18N-06 [S3] |
| 1.5.3 | 1 | I18N-06 [S3] |
| 1.5.4 | 5 | I18N-09 [S3], SEC-06 [S2], SEC-10 [S3], ARC-04 [S3], ARC-06 [S4] |
| 1.5.5 | 3 | SRCH-05 [S4], SEC-09 [S3], ARC-02 [S2] |
| 1.6.1 | 4 | ACT-12 [S2], HTTP-09 [S4], SEC-09 [S3], ARC-05 [S3] |
| Stage 0 | 3 | ACT-12 [S2], IDX-05 [S4], ARC-03 [S3] |
| Stage 1 | 6 | RES-01 [S2], ACT-05 [S3], CTL-05 [S4], ENM-01 [S2], I18N-01 [S2], ARC-01 [S2] |
| Stage 3 | 1 | CTL-07 [S3] |
| Stage 4 | 12 | RES-11 [S2], PERF-02 [S2], PERF-09 [S4], I18N-01 [S2], I18N-05 [S3], I18N-08 [S3], ERR-07 [S3], SEC-13 [S3], FE-01 [S3], FE-02 [S2], FE-04 [S2], FE-06 [S3] |
| Stage 5 | 1 | ARC-01 [S2] |

## Appendix B. How this plan was checked

- Leaf ids in sections 1 and 6 to 12 were compared with the tree in `.unlazy/backend-modernization/PLAN.md` (1.1 to 1.6.1).
- Every `path:line` in this file was resolved by the same script used for the other documents (file exists, line in range); semantic spot checks were made for the amendment table, the not-applicable section and the quoted line numbers.
- The not-applicable claims were re-run as greps against the working tree, which equals the baseline commit for tracked files (`git status --short` showed only the untracked `docs/` and `tools/`).
