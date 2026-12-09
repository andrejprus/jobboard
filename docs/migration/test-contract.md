# Test contract: what constrains the refactor, and what a deliberate update looks like

Leaf 1.1.3, document 3 of 4 (see `inventory.md`, `strings-inventory.md`, `plan.md`). Date of the audit: 2026-12-09.
Everything below is read-only analysis; nothing was changed in the repository except the four files in `docs/migration/` owned by this leaf.

Evidence labels: READ = I read the file at the cited line. RAN = I ran a read-only command and saw its output (counts, greps, a Python cross-check of names). MEASURED = number taken from another agent's harness output (`docs/perf/`). UNVERIFIED = a prediction I could not check without running a gate or editing code.

What I did NOT do: I did not execute any `.unlazy/checks` gate, PHPUnit or Vitest (the brief forbids `build.mjs` and the gates have side effects on the live DB fingerprint check and `public/build`). So "this test breaks when X changes" is derived from reading the assertion; it is a READ-level prediction, not an observed failure, unless labelled RAN.

## 0. Snapshot

| Fact | Value | Evidence |
|---|---|---|
| PHP test methods | 133 `public function test_` in 24 files: 121 in 20 files under `tests/Feature`, 12 in 4 files under `tests/Unit` (132 distinct names, one name occurs twice) | RAN grep and a Python name collection |
| PHP request calls | 173 `getJson/postJson/putJson/deleteJson/patchJson` calls, every one with a literal `/api/...` path; no test builds a URL from a route name | RAN grep (`route(` finds nothing in `tests/Feature` except test method names) |
| PHP auth helpers | 79 `Sanctum::actingAs`; 3 bearer-token requests (`withToken` at `AuthTest.php:53,225,234`) | RAN grep |
| JS test files / tests | 16 files under `tests/js` (plus `helpers.js`, `setup.js`); 156 `it(`/`test(` lines plus one `.each` = 157 call sites; 154 distinct titles | RAN grep and Python |
| JS mounting | all 113 component mounts go through `mountPage` in `tests/js/helpers.js:36-47`; zero direct `mount(` and zero `shallowMount` | RAN grep |
| JS mocking | 13 files `vi.mock('@/services/api', ...)`, so no JS test talks to the server and no JS test constrains a server payload | RAN grep |
| JS text pins | 135 `toContain/toMatch` calls and 175 `.text()` reads (overlapping), all English literals | RAN grep |
| JS structure pins | 39 `data-test` attribute lines in `resources/js`; the tests use 34 distinct `data-test` selectors in 127 places | RAN grep |
| Bug inventories | `.unlazy/bugs-php.json` 16 entries (B1-B16) naming 21 test methods; `.unlazy/bugs-js.json` 24 entries (F1-F24) naming 41 test titles; every name exists today (0 missing) | RAN Python cross-check |
| Gates | 8 scripts G1-G8 in `.unlazy/checks/` | READ |

Two properties of this suite drive everything else:

1. The PHP tests pin the current wire format (literal paths, exact bodies, raw paginator keys, English strings), while the JS tests pin the current DOM and English text but mock the server completely. Nothing links the two halves, so a server change that drops a field the SPA reads passes both suites. Section 7 proposes a contract test for that gap.
2. The gates demand 100% method and statement coverage of `app/`, `database/factories`, `database/seeders` and `database/migrations` (`php-tests.mjs:54-66`) and 100% function coverage of every `.js`/`.vue` file (`js-tests.mjs:27-36`). Every new class, branch and migration needs a test that executes it, and TypeScript files are outside both measurements.

## 1. The enforcement chain

`.unlazy/checks/*.mjs` (G1-G7) and `live-smoke.sh` (G8) run the test suites and add their own assertions. `lib.mjs:86-89` requires an entry for B1-B16 and F1-F24; `lib.mjs:107-116` requires every test named in `.unlazy/bugs-php.json` / `bugs-js.json` to have run in the same JUnit report and passed, matching by exact name, by suffix ` > <title>` or by `endsWith(title)` (`lib.mjs:111`). So:

- A regression test may be rewritten freely but must keep its method name or title (a rename needs the JSON edited in the same change).
- A regression test must run, not be skipped: `php-tests.mjs:35` and `js-tests.mjs:24` fail on any skipped test.
- `.unlazy/checks/**`, `.unlazy/bugs-*.json`, `phpunit.xml` and `tests/TestCase.php` have no owner among the leaf glob lists of the driver dispatch table. Only the driver (or a leaf the driver names) edits them. Section 6 lists every edit this refactor needs there.

## 2. Gate by gate: what each one enforces and where the refactor will trip it

| Gate | Script and key lines | Enforces | Trap for the refactor | Deliberate change needed (editor) |
|---|---|---|---|---|
| G1 structure | `structure.mjs:6-8,10-16,18-19,23` | No `backend/` or `frontend/` directory; 16 required paths including `routes/api.php`, `app/Http/Controllers/Api`, `resources/js/app.js`, `resources/js/App.vue`, `vite.config.js`, `vitest.config.js`, `resources/css/tailwind.css`, `resources/scss/app.scss`; exactly one `package.json` and one `composer.json` outside `node_modules vendor .git .unlazy storage public` (`lib.mjs:44`) | Renaming the entry to `main.ts`, `App.vue` to anything else, or `vite.config.js` to `.ts` fails G1. A Playwright package with its own `package.json` (for example `e2e/package.json`) fails line 19. `routes/api.php` must still exist when routes move to `routes/api/v1/*.php`. `app/Http/Controllers/Api` must still exist (it will, as the parent of `V1/`) | Keep the JS-named entry files, or the driver edits `structure.mjs:10-16` in the same commit as the rename. Playwright and tooling share the root `package.json` |
| G2 tailwind | `tailwind.mjs:11-17,105-112` | Needs network (`npm view`, line 11); installed Tailwind packages equal npm latest and `package.json` declares `^latest`; every class in `.vue`, `.blade.php` and `.js` is a canonical Tailwind v4 class | New Blade SEO pages in `resources/views` are scanned (line 106); a non-canonical class in them fails. A Tailwind bump needs the exact `^latest` spec. Offline machines cannot pass the gate | Driver only; note it in `plan.md` as network-dependent |
| G3 hygiene | `hygiene.mjs:7-13,24-27` | Five regexes over `resources/js/**/*.vue\|js`: direct axios import (only `services/api.js` allowed), `localStorage.getItem\|setItem('token'\|'user')`, an `Authorization` header literal, a localhost host, a blocking `alert(` | `.ts` files are not scanned (line 24), so the rules silently stop applying to everything converted to TypeScript. Line 25 also needs more than 20 `.vue\|.js` files; after conversion fewer may remain | Before 1.4.1 converts files, port the five rules to ESLint (`no-restricted-imports`, `no-restricted-syntax`) and to an architecture check (1.5.4), then driver widens `hygiene.mjs:24` to `.ts` |
| G4 routes | `routes.mjs:9-27` | Boots the app, every route whose action is `Class@method` under `App\` must resolve to an existing method; more than 20 `api/` routes; `checked >= api` | Invokable controllers are fine: Laravel stores them as `Class@__invoke` (`vendor/laravel/framework/src/Illuminate/Routing/RouteAction.php:94`), so line 15 does not skip them and `method_exists($class,'__invoke')` passes. The control on line 11 names `App\Http\Controllers\Api\JobController::definitelyMissing`; once that class moves, `class_exists` is false, the control can no longer fail and proves nothing. Closure routes (line 15) are skipped, so a closure route escapes the check. Legacy aliases double the count, harmless | Driver edits line 11 to name a class that exists after the move; optionally adds a rule that no `api/` route is a closure |
| G5 php-tests | `php-tests.mjs:8-18,23-26,30-35,54-66,68,70-71`; `lib.mjs:33-42` | PHP must be 8.6.x at a hard-coded absolute path (`lib.mjs:9-10`); live DB must exist and have users (line 18) and its fingerprint must not change (71); pcov loaded per process (line 24); no failed or skipped test; every method of every class under the four source dirs executed (58) and every statement executed (66), including migration `up()` and `down()` bodies; regression names present (68) | See section 6 recipes R9-R11: every new branch needs a test, migrations need a real `down()`, a SQLite-version guard inside a migration would be an uncovered branch, DTO/Resource/Action classes all count. PHP 8.6 path and ini are machine-specific (INV-ARC-02). Whether the gate passes on this machine today was not run by me; pcov is not loaded by default and loads per process (`environment-compat.md:35,194`) | `phpunit.xml` suites and `<source>` (driver); portability edit of `lib.mjs:9-10,56` (driver, before 1.5.5 CI) |
| G6 js-tests | `js-tests.mjs:12-16,24,27-36,38-39`; `vitest.config.js:16,25` | Vitest passes with no skips; every `.js\|.vue` under `resources/js` appears in the coverage report with 100% function coverage; total functions above 50; regression titles present; `public/hot` untouched | Vitest only includes `tests/js/**/*.{test,spec}.js` (`vitest.config.js:16`), so a `*.test.ts` is silently never run. Coverage includes only `resources/js/**/*.{js,vue}` (line 25) and the gate walks only `.js\|.vue` (`js-tests.mjs:27`), so converted `.ts` modules fall out of the 100% requirement without any failure | One change set by 1.4.1 plus the driver: widen `vitest.config.js:16,25` to `{js,ts}`, `js-tests.mjs:27` to `\.(js\|ts\|vue)$`, `hygiene.mjs:24`, `source-hygiene.test.js:19`. Do this before the first `.ts` file lands |
| G7 build | `build.mjs:8,11-17` | Deletes `public/build/manifest.json` first (line 8), runs `npm run build`, fails if the output matches `warn\|warning`, requires all three manifest entries (`resources/css/tailwind.css`, `resources/scss/app.scss`, `resources/js/app.js`) | Not to be run by leaf agents (it removes the manifest the running site serves). Any warning in the build output (chunk-size, deprecated option, sass) fails the gate: lazy per-locale chunks must keep each chunk under the warn limit or `build.chunkSizeWarningLimit` must be set deliberately. Entry name `resources/js/app.js` is hard-coded in the manifest check | Driver only; the build gate is run once per stage by the driver, not by leaves |
| G8 live-smoke | `live-smoke.sh:14-18,20-28,43-51,56,66-69,74-75` | Against `https://jobboard.test`: SPA paths return the shell; `/api/jobs`, `/api/jobs/{slug}`, lookups return 200 with `data[0].slug` and `id,title,company,category,type,skills,status` keys (lines 21,26); a real login; `/api/user` has `role`, `skills`, `company` at the top level (line 45); employer and seeker endpoints; resume upload returns 201 with `application.resume_path` and `GET /storage/$RESUME` returns 200 (line 69); mail reaches Mailpit; logout | Line 69 pins the public-disk resume URL, so private CV storage fails G8 by design. Lines 21-26 pin the `{data}` list and detail shape of jobs; lines 50,55,61 read employer/seeker application lists as bare arrays (`[0]['id']`, `a['job_id']`), so changing those to `{data: [...]}` fails G8; line 47 pins 200 for the four employer lists and line 56 pins 403 for a seeker on `/api/candidates`. It logs in with `password` and writes a token row (the brief forbids running it) | Driver edits lines 21-26,45,50-55,61,69 in the same change that alters those shapes; line 69 becomes an authorized download through the employer session (200) plus an anonymous 401/403 check |

## 3. Bug-inventory mapping (B1-B16, F1-F24)

Test names below are the exact strings in the JSON. "Risk" says which planned change can break the test body; the name must survive in every case (section 1).

### 3.1 PHP (`.unlazy/bugs-php.json`)

| Id | Regression test method | File | Planned change that touches it | Risk |
|---|---|---|---|---|
| B1 | `test_regression_company_routes_are_implemented` | `CompanyTest.php` | Companies move to Resources and v1 | raw paginator keys at `CompanyTest.php:42-47`; `assertExactJson` at `:93,:147` |
| B2 | `test_regression_update_job_route_is_implemented` | `JobTest.php:259` | `PUT /api/jobs/{id}` stays id-addressed (`RoleAccessTest.php:31`); UpdateJobRequest becomes a FormRequest per module | `JobRequestsTest.php:36-50` instantiates the request classes by name |
| B3 | `test_regression_store_job_strips_company_name_and_skills_from_the_insert` | `JobTest.php:171` | Action/DTO for job creation | the DTO must not forward `company_name` or `skills` to `create()` (`JobTest.php:171-193`) |
| B4 | `test_regression_destroy_job_by_employer_without_company_is_forbidden` | `JobTest.php:389` | Policy replaces inline check | policy must answer 403 for an employer with `company === null` |
| B5 | `test_regression_register_logs_the_spa_into_the_session` | `AuthTest.php` | RegisterUser action | session login must remain in the request cycle |
| B6 | `test_regression_login_regenerates_the_session_id` | `AuthTest.php` | LoginUser action | `session()->regenerate()` must remain (INV section 18 table) |
| B7 | `test_regression_user_endpoint_includes_skills_and_company` | `AuthTest.php` | UserResource | `skills` and `company` must stay top-level on `/api/user`; G8 reads them at `live-smoke.sh:45` |
| B8 | `test_regression_candidate_routes_require_an_employer_and_job_ownership`, `test_regression_employer_routes_reject_seekers_and_guests` | `CandidateTest.php`, `RoleAccessTest.php:37-57` | Role middleware or policies; error envelope | exact bodies at `CandidateTest.php:166,175` and `RoleAccessTest.php:52` |
| B9 | `test_regression_candidate_search_supports_boolean_queries`, `test_regression_skills_filter_accepts_arrays_and_comma_separated_ids_and_ranks_by_matches` | `CandidateTest.php` | FTS5/trigram search and the shared Search layer | boolean semantics (AND, OR, NOT, quotes, `-term`) must be reproduced; the LIKE fallback must stay |
| B10 | `test_regression_match_always_returns_the_job_and_a_paginator`, `test_regression_match_orders_seekers_by_matched_skill_count` | `CandidateTest.php:192-198` | Candidate Resource, cursor/numbered pages | `assertExactJsonStructure` pins the key set `job{id,title,slug}` plus a raw paginator under `candidates` |
| B11 | `test_regression_employers_cannot_apply_and_closed_jobs_reject_applications`, `test_regression_applying_twice_returns_409` | `ApplicationTest.php:85,91,105` | Apply action, enums, envelope | 403/422/409 and exact messages; `Mail::assertNothingSent` at `:94,:108` |
| B12 | `test_regression_chat_requires_a_real_seeker_and_the_employers_own_job` | `ChatTest.php:58-83` | Chat action, policy | the same file pins exact messages elsewhere at `ChatTest.php:106,164,188` |
| B13 | `test_regression_email_renders_markdown_and_links_to_the_employer_dashboard` | `JobAppliedMailTest.php:36-54` | Mail localisation and queueing | rendered HTML regexes (`<h1>`, `<li><strong>Name:</strong>`, the `button` anchor) pin the markdown view `emails.job-applied` (`:30`) |
| B14 | `test_regression_seeder_runs_and_every_company_is_owned_by_an_employer`, `test_regression_company_factory_owner_is_an_employer_and_new_factories_exist` | `DatabaseSeederTest.php`, `FactoryTest.php` | Enums on `role`/`status`; seed counts | exact counts at `DatabaseSeederTest.php:23-55` (see 4.8) |
| B15 | `test_regression_spa_paths_that_merely_start_with_reserved_words_reach_the_spa` | `WebRoutesTest.php:32-37` | New server routes (Blade SEO pages, `/api/v1`, private download route) | the catch-all exclusion at `routes/web.php:8` must keep letting `/updates /upload /apiary /api-docs /sanctums /storagex /up/more` reach the SPA |
| B16 | `test_regression_job_resource_exposes_ids_company_details_and_skills` | `JobTest.php:138-170` | JobResource changes (ISO dates, `created_at`) | `'ago'` at `JobTest.php:154` and the exact array in `JobResourceTest.php:51-65` |

### 3.2 JS (`.unlazy/bugs-js.json`)

| Id | File (all under `tests/js/`) | Planned change that touches it | Risk |
|---|---|---|---|
| F1 | `views/JobShow.test.js` (5 titles) | typed client, i18n, `{data}` unwrap | English text, `/jobs/${SLUG}` call, 409 message path |
| F2 | `views/ChatView.test.js` | chat cursor history, typed client | auth store user for "mine" detection |
| F3 | `source-hygiene.test.js`, `views/employer-views.test.js` | TypeScript, ESLint | the test scans `.js\|.vue` only (`source-hygiene.test.js:19`); it forbids `Authorization\|Bearer` anywhere in source text (`:29`) and any `localStorage.<x>` (`:28`) |
| F4 | `views/employer-views.test.js` | candidate match Resource | `/jobs/43/matches` URL and `{job, candidates}` shape |
| F5 | `views/Profile.test.js` | profile skills | `/user` and `/profile/skills` calls |
| F6 | `router.test.js`, `views/auth-views.test.js` | router guard in TypeScript; `meta.role` | route names and `meta` are re-used by `helpers.js:14-19` |
| F7 | `stores/auth.test.js`, `views/auth-views.test.js` | central error format | reads `response.data.errors` (`stores/auth.js:38`) |
| F8 | `components/SkillPicker.test.js` | search layer | encoded `params`, `/skills` |
| F9 | `views/Profile.test.js` | seeker applications Resource | `/seeker/applications` call |
| F10 | `components/components.test.js`, `views/employer-views.test.js` | status labels become translated enum labels | badge style per status value |
| F11 | `source-hygiene.test.js` | Tailwind and shadcn-style components | removed v3 classes; reads `resources/css/tailwind.css` |
| F12 | `services/api.test.js` | typed API client | FormData must not be forced to JSON (no default Content-Type) |
| F13 | `router.test.js` | router | unknown paths render the not-found page |
| F14 | `components/components.test.js` | JobCard i18n | ellipsis only when cut |
| F15 | `components/SkillPicker.test.js` | SkillPicker rewrite | Enter picks the first suggestion |
| F16 | `views/jobs-views.test.js` | TanStack Query | list always starts at page 1 |
| F17 | `components/components.test.js` | JobFilters (debounce) | cancel on unmount |
| F18 | `views/employer-views.test.js` | employer dashboard | link to matches for jobs with no applications |
| F19 | `views/ChatView.test.js` | chat | failed message keeps typed text |
| F20 | `views/jobs-views.test.js` | job form | general error for non-422 |
| F21 | `views/employer-views.test.js` | resume alerts | load error displayed |
| F22 | `views/employer-views.test.js` (2 titles) | dialog markup change (a headless dialog library such as reka-ui belongs to scope `frontend-ux`, `plan.md` section 8) | structural: pins "panel is a positioned box after the overlay" and `[role="dialog"]` lookups; a portalled dialog changes the DOM (see R13) |
| F23 | `App.test.js` (2 titles) | header redesign | `nav a`, `nav > div` selectors (`App.test.js:11-17`) |
| F24 | `App.test.js` | app shell | flex-column root with growing main |

## 4. PHP pins by theme

Format: where, what is pinned, what breaks it, who edits. "Leaf" is the owner of the test file according to the module split (section 5).

### 4.1 Exact error and message bodies (break when the error envelope gains `code`, `status`, `correlation_id`)

`assertExactJson(['message' => ...])` on an error body, 14 sites, all of them English text from controllers or middleware (`EnsureUserHasRole.php:18` for the role messages):

- `ApplicationTest.php:85,91,105,207`
- `CandidateTest.php:166,175`
- `ChatTest.php:106,164,188`
- `CompanyTest.php:93,147`
- `ResumeAlertTest.php:69`
- `RoleAccessTest.php:52,72` (inside loops: 12 employer routes at `:22-33` and 2 seeker routes at `:62` are executed)
- plus `Unit/EnsureUserHasRoleTest.php:35`, which compares the decoded JSON body of the middleware response with `assertSame` against a one-key array.

Subset assertions that survive an extended envelope as long as the English text is byte-identical: `AuthTest.php:216,275` (`Unauthenticated.`), `JobTest.php:252,340,380`, `ApplicationTest.php:53` (success text), `WebRoutesTest.php:41-43` (`assertJsonStructure(['message'])`), `CompanyTest.php:63,114`, `JobTest.php:131-136`.

Validation failures: 30 `assertJsonValidationErrors` sites in 8 files check field keys; only `AuthTest.php:146` pins a message text (`The provided credentials do not match our records.`, Laravel's `auth.failed` wording). They survive an envelope that keeps top-level `errors` as `{field: [messages]}`.

Success-message bodies that are also exact: `SkillAndProfileTest.php:69-72` (`message` plus `skills` array), `AuthTest.php:228` (`Logged out successfully`), `JobTest.php:368` (`Job deleted successfully`). They break if success messages move into a `{data, message}` wrapper.

### 4.2 Token and session handling

- Register and login must return a `token` key and write one `personal_access_tokens` row: `AuthTest.php:41` (structure), `:53` (the returned token authenticates a request), `:136-137` (token not empty, one row), `:157` (zero rows after a failed login), `:222-234` (logout deletes only the current token, `other_device` survives, `:230-231`), `:258`.
- The SPA never reads that token (`resources/js/services/api.js:8-16`, hygiene rules). Removing the token from register/login (the secure end state, INV-SEC-01/02) is therefore a deliberate contract change that edits those lines. `plan.md` decision D2 recommends that the legacy `/api/*` aliases keep returning `token` (these tests stay green untouched) while `/api/v1` stops issuing it and gains a separate, named, expiring token endpoint; the v1 contract tests then assert that `token` is absent.

### 4.3 Pagination and list envelopes

- Raw paginator keys, jobs excluded: `CompanyTest.php:42-47` (`total`, `current_page`, `data.N.jobs_count`), `CandidateTest.php:65-66` (`total`, `per_page` = 15), `:111-155` (many `total` reads), `:190-198` exact key set of the nested `candidates` paginator (`current_page, data, first_page_url, from, last_page, last_page_url, links, next_page_url, path, per_page, prev_page_url, to, total`).
- Resource envelope for jobs: `JobTest.php:72-75` (`meta.current_page`, `meta.last_page`, `meta.total`, `links.first/last/prev/next`).
- Page size 10 for jobs is pinned: `JobTest.php:78-97` (12 jobs, first page has 10, second page 2, `meta.last_page` 2). The driver convention is default 15. Either the Jobs module keeps its own default of 10 through `config/api.php` (recommended: the SPA reads only `meta.current_page/last_page/total`, `stores/job.js:30-33`) or `JobTest.php:78-97` is rewritten to 15 in the Jobs leaf with a note in its commit.
- Bare arrays: employer and seeker application lists and conversations are JSON arrays at the top level (`ApplicationTest.php:173` structure starts with `[[...]]`, `live-smoke.sh:50,55,61`, `LookupTest.php:21,32`, `SkillAndProfileTest.php:32`). Wrapping them in `{data}` is a shape change listed in R4.

### 4.4 Job resource

- `Unit/JobResourceTest.php:51-65` compares the entire resource array with `assertSame`, including `'created_at' => '2 days ago'` and `'posted_at' => '2026-03-08T12:00:00+00:00'`; `:69-78` pins `skills` as `[id, name]` pairs only when loaded.
- `JobTest.php:153-154` pins `posted_at` as `2026-01-02T03:04:05+00:00` and `created_at` containing `ago`.
- `G8` pins the key set at `live-smoke.sh:26`.
- Moving to ISO 8601 dates and client-side relative time (INV-RES-11) changes the contract at exactly these three places plus `tests/js/helpers.js:88` and `components/components.test.js:23` (`2 hours ago`). Do it as one atomic change with the SPA formatter (Stage 4), or keep `created_at` as the English text in the legacy alias only.

### 4.5 Storage, mail and log

- Resume upload pins the public disk: `ApplicationTest.php:30` (`Storage::fake('public')`), `:61` (`Storage::disk('public')->assertExists($path)`), `:59,62` (path in body and database), `FactoryTest.php:71` (path starts with `resumes/`), `WebRoutesTest.php:45-49` (`/storage/resumes/missing.pdf` is 403 or 404 and is never the SPA shell), `live-smoke.sh:69`.
- Mail: `ApplicationTest.php:31,64,94,108` use `Mail::fake()` and `assertSent`. A queued mailable fails `assertSent` (`vendor/laravel/framework/src/Illuminate/Support/Testing/Fakes/MailFake.php:76` shows the "did you mean assertQueued" branch), so moving to a queue changes these four lines to `assertQueued` (R8).
- The mail-failure test pins a synchronous call and an exact log string: `ApplicationTest.php:142-152` (`Mail::shouldReceive('to')->once()->with('boss@example.com')->andThrow(...)`, `Log::shouldHaveReceived('error')->once()->with('Failed to send job application email: SMTP down')`). INV-ERR-05 recommends not logging the raw exception message; that is a deliberate edit of line 151.
- Mail content: `JobAppliedMailTest.php:29-33` pins subject `New Job Application: Vue Developer`, the markdown view name `emails.job-applied`, and `with` equal to exactly `['dashboardUrl' => ...]` (adding a `locale` key breaks `:31`); `:36-54` pin HTML structure; `:61` pins `No cover letter provided.`.

### 4.6 Enum-cast sensitivity (string literals compared with `assertSame`)

Casting `users.role`, `job_listings.status` or `applications.status` to a backed enum makes `$model->role` an enum instance. 18 `assertSame('<string>', $model->attr)` sites then fail:

- `DatabaseSeederTest.php:35,41`
- `FactoryTest.php:26,31,32,34,40,53,69,70,75,76,84` (11 sites)
- `ModelRelationsTest.php:82,98,99,108`
- `JobTest.php:289`

Not affected: JSON output (enum value serialises as the string), `forceFill(['role' => 'employer'])` in `ModelHelpersTest.php:15` and `EnsureUserHasRoleTest.php:23,31,38` (the cast accepts the backing value), factory states and `create(['status' => 'closed'])` (accepted), `JobRequestsTest.php:89,93` (rule-level strings; `Rule::enum` still rejects `archived`). A broader literal count is 93 quoted occurrences in 26 files (INV-ENM-05); only the 18 above need edits.

### 4.7 Routes, middleware and the SPA shell

- `ApplicationBootTest.php:21-22`: the `role` alias must map to `EnsureUserHasRole` and `GET /api/candidates` must carry the middleware string `role:employer`. Replacing route middleware with policies, a different alias or the v1 path (`/api/candidates` still matches through the legacy alias) changes line 22.
- `RoleAccessTest.php:22-33,62`: 12 employer routes, 2 seeker routes by literal path and method, expecting 401 for guests, then 403 with the exact role message for the wrong role, before validation or model lookup. The authorization check therefore must run before validation (a FormRequest `authorize()` or route middleware, never inside the action after validation).
- `WebRoutesTest.php:22` pins `<title>` equal to `config('app.name')` (INV-I18N-08: no per-route titles; a server-rendered title for SEO pages is a deliberate edit); `:27` lists the SPA paths; `:34` the reserved-word paths; `:41-53` the reserved prefixes.

### 4.8 Migrations, factories, seeder

- `MigrationTest.php:13-17` is the table list; `:19-33` runs `migrate:reset` and `migrate` and asserts every listed table is dropped and recreated; `:30-32` pins three column sets. Any new table (FTS5 virtual table, rate-limit table) must be appended to `TABLES`, and every new migration needs a working `down()` or `migrate:reset` fails and the statement coverage of that file stays below 100%.
- `DatabaseSeederTest.php:23-55` pins exact seed counts (21 companies, 5 jobs for the demo employer, 5 job types, 8 categories, 15 skills, 11 seekers) and ranges (5 + 20x2 .. 5 + 20x6 jobs, `:53-54`). Seeding more data for performance work must go through the perf harness (`tools/perf/dataset.php`), not through `DatabaseSeeder`.
- `FactoryTest.php` and `ModelRelationsTest.php` assert relationship wiring and enum string values (4.6).

## 5. Test-file ownership proposal (for `plan.md`)

| Test files | Owner leaf | Why |
|---|---|---|
| `JobTest`, `LookupTest`, `JobRequestsTest`, `JobListingScopesTest`, `Unit/JobResourceTest` | 1.3.1 | Jobs and lookups |
| `BooleanSearchQueryTest`, `Unit/BooleanSearchParseTest` | 1.2.3 | Search layer |
| `CompanyTest`, `ApplicationTest`, `JobAppliedMailTest` | 1.3.2 | Companies, applications, mail |
| `CandidateTest`, `SkillAndProfileTest`, `ResumeAlertTest` | 1.3.3 | Candidates, skills, alerts |
| `AuthTest`, `ChatTest`, `RoleAccessTest`, `Unit/EnsureUserHasRoleTest` | 1.3.4 (as in the driver table) | Account, messages; `RoleAccessTest` spans all modules but is assigned here |
| `Unit/ModelHelpersTest` | none in the driver table; proposed 1.3.4 (`plan.md` A5) | Role helpers on `User` |
| `ApplicationBootTest`, `WebRoutesTest`, `MigrationTest`, `FactoryTest`, `ModelRelationsTest`, `DatabaseSeederTest` | 1.3.5 (as in the driver table) | Integration |
| The exact lines listed in 4.1 (error bodies) and 4.6 (enum assertions) | 1.2.2 for those lines only, in wave 3 (`plan.md` A1 and A2) | They break in Stage 1, before their owners run |
| `tests/TestCase.php`, `phpunit.xml`, `.unlazy/**`, `tests/js/helpers.js`, `tests/js/setup.js`, `vitest.config.js` | driver (or 1.4.1 for the JS ones) | No leaf glob contains them |

Rule for Stage 2: no module leaf edits `tests/TestCase.php`. New helpers go into `tests/Support/<Module>/**` (`plan.md` A10), so parallel leaves never touch the same file.

## 6. Deliberate-update recipes

Each recipe says what to change, who changes it, and how to prove it. "Pinned sites" are verified line numbers from sections 3 to 4.

### R1. A route moves, or gains a canonical `/api/v1` path

- Existing PHP tests use literal `/api/...` paths (173 calls). If the legacy alias keeps every path and method, they keep passing unchanged and become the compatibility suite.
- Add (do not edit) a parity test, `tests/Feature/Foundation/V1ParityTest.php` (inside leaf 1.2.2's `tests/Feature/Foundation/**` glob, so it needs no `phpunit.xml` edit; it iterates `Route::getRoutes()` so it covers module routes as they land), that for every legacy route fires the same request at `/api/v1/...`, asserts the same status and, under the shape switch of `plan.md` D1, the documented key difference, and that the legacy path answers with `Deprecation`, `Sunset` and `Link` headers. `plan.md` A6 describes how the same module route files are loaded twice with different name prefixes so the names never collide.
- Route names: if the v1 group and the legacy alias group both declare `->name('jobs.index')`, `route:cache` fails with `LogicException: Unable to prepare route [...] for serialization. Another route has already been assigned name [...]` (`vendor/laravel/framework/src/Illuminate/Routing/AbstractRouteCollection.php:253`). Name only the v1 routes and leave the aliases unnamed (current state: no route is named, INV-CTL-01). Add a test that runs `route:cache` followed by `route:clear` against a copy.
- `routes.mjs` still passes (R2). `ApplicationBootTest.php:22` still passes because the legacy `/api/candidates` route keeps the `role:employer` middleware string; if that route is instead redirected, update the line to the v1 URI in the same commit.
- `WebRoutesTest.php:34` and `routes/web.php:8` must be updated when any new top-level prefix is added (for example `/jobs/{slug}` as a server-rendered SEO page replaces SPA catch-all behaviour for that path; `WebRoutesTest.php:27` lists `/jobs/some-slug` as an SPA path and must change to assert the Blade page).

### R2. Controllers become invokable or move to `Api/V1/<Module>`

- `routes.mjs` accepts them (`RouteAction.php:94` adds `@__invoke`). No file under `tests/` references a class in `App\Http\Controllers` (RAN grep), so tests do not break. The one reference in the gates is `routes.mjs:11`, which becomes vacuous (see G4).
- `JobRequestsTest.php:5-6` imports `StoreJobRequest` and `UpdateJobRequest` and `JobResourceTest.php:5` imports `JobResource`; these tests name classes, so moving or renaming a FormRequest or Resource is a deliberate import edit in the owning leaf (1.3.1) and the legacy flat files have to be deleted by one named owner (see the open item in `plan.md`).

### R3. The central error envelope (`message`, `code`, `status`, `correlation_id`, `errors`)

- Breaks the 14 exact error bodies plus `EnsureUserHasRoleTest.php:35` listed in 4.1.
- Edit pattern (illustrative `code` value, the real code names are the driver's decision):

  Before (`ApplicationTest.php:85`):
  `->assertExactJson(['message' => 'This action is only available to seekers.']);`

  After:
  `->assertJson(['message' => 'This action is only available to seekers.', 'code' => 'forbidden', 'status' => 403])->assertJsonStructure(['message', 'code', 'status', 'correlation_id']);`

- The English message must stay byte-identical, so `lang/en/errors.php` (or the module file) carries the same sentence as the old literal. Then only the exact-body assertions change and the 60-plus subset assertions do not.
- Laravel's default texts (`Unauthenticated.`, `No query results for model [...]`) are exposed today (INV-ERR-02). Replacing the 404 text is intended; the tests that match on it are only `assertJsonStructure(['message'])` sites, so they survive.
- 1.2.2 performs this edit in Stage 1 as the only writer, touching exactly the lines in 4.1 and nothing else in those files, so Stage 1 can exit with green suites before Stage 2 starts.
- JS side: `services/api.js:19-27` reads `data.message`; `stores/auth.js:38`, `Employer/ResumeAlerts.vue:36`, `Jobs/JobShow.vue:93`, `Jobs/JobCreate.vue:61` read `data.errors`. Keeping both keys at the top level means no JS test changes; JS tests pin them at `services/api.test.js:55,59,60` and `stores/auth.test.js:58,130`.

### R4. Success shapes are normalised to `{data}` (or cursor variant)

Pinned sites that break, by shape:

- Login/register `{user, token}`: `AuthTest.php:41`.
- Apply `{message, application}`: `ApplicationTest.php:53,59`.
- Profile skills `{message, skills}`: `SkillAndProfileTest.php:69-72` (exact).
- Candidate match `{job, candidates}`: `CandidateTest.php:190-198` (exact structure).
- Bare arrays: `ApplicationTest.php:173`, `LookupTest.php:21,32`, `SkillAndProfileTest.php:32`, and in G8 `live-smoke.sh:50,55,61`.
- Raw paginators: `CompanyTest.php:42-49`, `CandidateTest.php:65-66,111-155`.
- Policy proposed in `plan.md` D1 (needs the driver's decision): one serialization switch. The v1 routes return the final shapes from Stage 2 on; the legacy `/api/*` aliases keep today's shapes (minus the S1 leak fields the SPA never reads), so every site above stays valid untouched because the existing PHP tests use only literal legacy paths (173 calls), `live-smoke.sh` stays valid, and the SPA keeps working until it moves to v1 in Stage 4. The v1 shapes are asserted by new tests. If the driver instead changes the shapes of the legacy paths in Stage 2, every site above is edited in the owning leaf, `live-smoke.sh` and 13 JS mock files change in the same stage, and the live SPA is broken until Stage 4; I recommend against it because the JS suite cannot detect a mismatch (section 7).

### R5. Enum casts

- Edit the 18 `assertSame` sites in 4.6: `assertSame(UserRole::Employer, $user->role)` or `->value`; this is mechanical.
- Apply the casts and edit the tests in one stage and one leaf. The driver table splits them (`User.php` to 1.3.4, `JobListing.php` to 1.3.1, `Application.php` to 1.3.2), but the 18 tests sit in files owned by 1.3.5. Recommendation in `plan.md`: 1.2.2 adds the enums, applies all three casts and edits the 18 lines in Stage 1, so no Stage 2 leaf touches them.
- SQLite stores these columns as `varchar CHECK (...)` (RAN `.schema`); adding a case such as `draft` or `archived` requires a table rebuild migration (INV-ENM-04), whose `down()` must also be covered.

### R6. Resume files move to a private disk with an authorized download

- Edit `ApplicationTest.php:30,61` to `Storage::fake('private')` and `Storage::disk('private')->assertExists($path)`; keep the `resumes/` prefix so `FactoryTest.php:71` holds.
- `WebRoutesTest.php:45-49` still passes (`/storage/...` is not the SPA). Add tests (new, in 1.3.2's file): an anonymous download is 401, a seeker who is not the applicant is 403, the job's employer is 200 with the right `Content-Disposition`, another employer is 403.
- The SPA link at `resources/js/views/Employer/EmployerDashboard.vue:130` (`'/storage/' + application.resume_path`) must change in the same release as the API, otherwise the employer dashboard link 404s. Keep the legacy `/storage/resumes/...` URL valid for the existing files during the migration or move them with a migration that has a covered `down()` (4 files in `storage/app/public/resumes` at my last listing, INV-SEC-01).
- `live-smoke.sh:69` is replaced by an authenticated download check (driver).

### R7. Error handling of the mail failure

`ApplicationTest.php:142-152` pins both the synchronous call (`:144`) and the exact log text (`:151`). Changing the log context (adding a correlation id, not logging the exception message) is a deliberate edit of line 151; keep the "applicant still gets 201" assertion at `:148`.

### R8. Queued mail and mail localisation

- Queueing: `ApplicationTest.php:64,94,108` change from `assertSent`/`assertNothingSent` to `assertQueued`/`assertNothingQueued`; the failing-SMTP test at `:142-152` is replaced by a job-failure test because the exception no longer happens in the request. `QUEUE_CONNECTION=sync` (`phpunit.xml:33`) means a queued mailable runs inline in tests, so the new test must fake the queue explicitly.
- Locale: the mail is rendered in the recipient's (employer's) locale, so `JobAppliedMailTest.php:31` (`with` exact) and `:29,33` (subject) change only if the new data or translated subject differs; with `lang/en` byte-identical subject and no extra `with` keys, they hold. Put the locale on the mailable (`->locale($employer->locale)`) rather than in `with`.

### R9. 100% statement coverage forbids defensive and driver-conditional code

`php-tests.mjs:54-66` fails on any uncovered statement in the four source roots. Consequences:

- No `if (DB::getDriverName() !== 'sqlite')` branch in `app/` or in a migration unless a test drives both sides; the project is SQLite-only, so the FTS5 fallback to `LIKE` must be a real, tested branch (an in-memory test that creates the virtual table, and one that drops it).
- Every enum method, DTO constructor body, Resource, Action, Query, Filter and Rule under `app/` needs a test that runs it. Readonly DTOs with promoted constructor properties and no body might not register as executable; whether pcov counts such methods was UNVERIFIED, so the first leaf that adds a DTO must run the gate against it.
- `phpunit.xml:15-22` is the source scope. New top-level source directories (for example `app/Support`) are inside `app/`; code placed in `routes/`, `config/` or `bootstrap/` is not measured.

### R10. New migrations

- Every migration: a real `down()` that restores the previous schema (run by `MigrationTest.php:25`), added table names appended to `MigrationTest::TABLES` (`:13-17`), tests that execute both directions (already done by that test), and no `throw` in `down()`.
- `users.locale` (1.2.2) and the new unique and composite indexes (INV-IDX) are plain column and index changes; FTS5 virtual tables and their triggers must be dropped in `down()` (leaf 1.2.3). Whether `Schema::hasTable` reports a virtual table is UNVERIFIED: the first FTS migration decides whether `TABLES` can list it or whether a direct `sqlite_master` assertion is needed.
- Adding unique constraints (apply race, one conversation per pair, company slug) converts duplicate inserts into integrity errors (INV-ERR-08); the exception handler change and the migration ship together, with tests for the 409/422 outcome.

### R11. Regression test renames

The JSON files match on `name === title`, ` > title` suffix or `endsWith(title)` (`lib.mjs:111`). To rename a test, edit the matching string in `.unlazy/bugs-php.json` or `.unlazy/bugs-js.json` in the same commit (driver). To rewrite a body, keep the name and keep the behaviour named in the entry's `summary`.

### R12. New test suites need a `phpunit.xml` edit

`phpunit.xml:7-14` defines only `Unit` and `Feature`. The plan adds `Architecture`, `Contract`, `Integration` and `Performance` suites. Placed under `tests/Feature` they would run with no edit, but a perf test would then run on every gate; placed in new directories they run only after the driver adds the suites. Also: `php-tests.mjs:25` runs `vendor/bin/phpunit` with no `--testsuite`, so all suites run in the gate and the whole run must stay 100% covered and fast. Architecture tests built on `nikic/php-parser` read files and are cheap; performance tests that need a seeded 1500-job dataset must be excluded from the gate suite and stay in `tools/perf`.

### R13. Frontend conversion and the JS gates

- TypeScript: do the gate widening in G6 and G3 above before the first `.ts` file. Until then a converted file escapes `hygiene.mjs`, `source-hygiene.test.js:19`, coverage and `js-tests.mjs:27`.
- `tests/js/helpers.js:44` mounts with `plugins: [pinia, router]` only. The first component that calls `useI18n()` throws in every test. Fix once, in `mountPage`: install a real `createI18n` loaded with the English messages. All 113 mounts go through it. `entry.test.js:21` imports `@/app.js`, so the entry installs i18n itself (renaming `app.js` breaks that import and G1/G7).
- English-text assertions stay valid only if `lang/en` UI values are byte-identical to today's literals (the 299 keys in `strings-inventory.md`). A deliberate content change is allowed only where the test is edited with it. Known case: `employer-views.test.js:224,290` pin `1 Matched Skills` / `2 Matched Skills` (a hand-rolled plural, INV-I18N-06); a correct English plural makes line 224 read `1 Matched Skill`. Edit that line in the same change and list it in the commit message.
- `localStorage`: `source-hygiene.test.js:28` forbids any `localStorage.<member>` in `.js|.vue`, stricter than `hygiene.mjs:9` (token and user keys only). Persisting the chosen UI language in `localStorage` therefore fails that test. Either store it in a cookie or in `users.locale`, or relax line 28 to the `token|user` keys and allowlist one locale module, as a deliberate edit by 1.4.1.
- `Authorization|Bearer` (`source-hygiene.test.js:29`) matches any occurrence in any `.js|.vue` text, including comments and translated strings. Keep those words out of `resources/js` source (JSON message files are not scanned, `.js` message modules would be).
- `entry.test.js:14-15,30` mocks and pins the boot calls (`/user`, `/jobs` with `{ params: { page: 1 } }`).
- `api.test.js:17,39` pins `baseURL` to `/api`. Pointing the typed client at `/api/v1` is a deliberate edit of these two lines, made in the same change as the client.
- Structural tests: `App.test.js:11-17` (`[role="dialog"]`, `nav a`, `nav > div`), the F22 pair and the F24 test pin DOM structure. A headless-component dialog that teleports to `body` (only if scope `frontend-ux` adopts one) makes `wrapper.find('[role="dialog"]')` return nothing. The recipe is to keep the regression title, rewrite the body to assert the same behaviour with the new DOM (query `document.body`, or `attachTo` and `findComponent`), and say so in the commit. The bug text in the JSON stays true only if the new markup still prevents it; if not, the driver edits the entry.
- Mock shapes: 57 `mockResolvedValue`/`mockImplementation` lines carry a `data:` body in the old envelope (`data: { data: [...] }` 10, `data: { user }` 7, `data: { message }` 5, `data: { job }` 2, `data: { application }` 1 by RAN grep). When the typed client unwraps `{data}`, those mocks and `helpers.js:21-29,88` fixtures change with it.

### R14. Gates that cannot run elsewhere

`lib.mjs:9-10` (absolute PHP and ini paths), `lib.mjs:56` and `live-smoke.sh:7` (`/private/tmp`), `php-tests.mjs:18` (a seeded live DB at `database/database.sqlite`), `tailwind.mjs:11` (network) and `live-smoke.sh:6` (`https://jobboard.test`, Mailpit at `127.0.0.1:8025`, line 64) make G2, G5 and G8 machine-bound. GitHub Actions on macOS, Linux and Windows (leaf 1.5.5) therefore needs either portable replacements or a documented "CI runs `composer test` and `npm test` plus the new architecture suites; the `.unlazy` gates run locally". The driver decides; `plan.md` records both options.

## 7. Gaps the existing tests cannot see (additions the plan asks for)

1. SPA read-set contract. JS tests mock the API and PHP tests never look at which fields the SPA reads, so dropping `employer.applications[].job.description` is invisible, and so is dropping a field the SPA does read. Each module leaf adds `tests/Feature/<Module>/SpaReadSetTest.php` in Stage 2 (inside the globs it already owns), one data set per endpoint listing the fields in `inventory.md` section 1.1, asserted with `assertJsonStructure` (not exact), plus a second assertion that the leaking fields listed in INV-RES-02 to INV-RES-08 are absent. The same file is the proof that "unused field removed" never removed a used one. Leaf 1.5.4 later consolidates them under `tests/Contract/**`.
2. Query budgets. `docs/perf/results-before.json` holds the baseline (41 endpoints, 292 queries, 46 duplicate statements, MEASURED). A test that counts queries for each endpoint on a small fixture (for example with `DB::listen`) turns the N+1 findings (INV-PERF) into a regression gate that runs inside the normal suite. Larger measurements stay in `tools/perf`.
3. Data isolation. Policy tests per module: user A cannot read or mutate user B's applications, conversations, alerts, company, resume file. Today the pinned 403s cover only some of the nine inline checks (INV-SEC-04).
4. Rate limits: one test per limiter category (`api-public`, `api-auth`, `api-search`, `api-write`, `api-chat`, `api-upload`) that proves a 429 after the threshold with a `Retry-After` header and the central envelope; today there is none (INV-HTTP-01). Use `RateLimiter::clear` in setup to avoid cross-test leakage (cache is `array` in `phpunit.xml:28`).
5. Locale: a test per supported locale that `Accept-Language` changes the error text, that an unsupported value falls back to `en`, that `users.locale` wins for authenticated users, and that the mail uses the recipient's locale. Locale files for `ru`, `uk`, `pl`, `lt`, `lv` need a plural-form test; the fixture RTL pseudo-locale proves `dir="rtl"` (no RTL locale ships).
6. Architecture tests (1.5.4): no `Controller` queries Eloquent directly beyond the allowed Query classes, no `response()->json(['message' =>` in `app/Http/Controllers`, no model `$guarded = []`, no `DB::raw` with variables, no `v-html` or `{!!`, no axios import outside the API client, no `localStorage` tokens, no hard-coded user-visible strings in Vue templates (the i18n ESLint plugin from the P0-B plan). The old G3 rules move there before `hygiene.mjs` is widened (G3 row).
7. Playwright with axe (1.5.5) runs outside `tests/js` and outside the gates; it must be wired in `package.json` scripts and must not add a second `package.json` (G1).

## 8. Reproduction (read-only)

- Counts: `grep -rh "public function test_" tests | wc -l` (133); `grep -rhE "^\s*(it|test)\(" tests/js | wc -l` (156).
- Names in the bug inventories exist: a Python script that collects `function test_*` from `tests/**/*.php` and `it(`/`test(` titles from `tests/js/**/*.js` and checks every `tests[]` entry of both JSON files: 0 missing (RAN).
- Exact-body sites: `grep -rn "assertExactJson" tests`; token sites: `grep -n "personal_access_tokens\|withToken" tests/Feature/AuthTest.php`; enum-sensitive sites: `grep -rn "assertSame(.*->role\|assertSame(.*->status" tests`.
- Route-name collision rule: `vendor/laravel/framework/src/Illuminate/Routing/AbstractRouteCollection.php:240-258`.
- No gate, PHPUnit or Vitest run was executed for this document.
