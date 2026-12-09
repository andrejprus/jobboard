# Gates: jobboard — one project, latest Tailwind, full tests, bugs fixed

OWNS: app/**, bootstrap/**, config/**, database/**, routes/**, resources/**, tests/**, public/vite.svg, package.json, package-lock.json, composer.json, composer.lock, phpunit.xml, vite.config.js, vitest.config.js, README.md, GATES.md, .unlazy/**

Scope: the jobboard app is a single Laravel 13 + Vue project at the repository root, uses the latest Tailwind with every template migrated, every function in app/, database/ and resources/js is executed by a passing test, every bug found in the audit (inventory below, mirrored in .unlazy/bugs-php.json and .unlazy/bugs-js.json) is fixed with a regression test, and the live EnvKit site works end to end.

- [x] G0: this ledger states outcomes that can fail
  CHECK: node /Users/a/.claude/skills/unlazy/scripts/gate-lint.mjs GATES.md
  EXPECT: LINT OK
  EVIDENCE: automatic-evidence=v1; definition-sha256=053c323d40e390987928fa4329a6940ace6b7bf567082870bc11b0e229af5cfd; exit=0; EXPECT=matched; output-sha256=07c98dab0107df0a40740c243115ab016b3c252f7c6e6e094b6e4a0a3463e7d5; output-bytes=269; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=7234142c9476/43 entries

- [x] G1: the app is one project at the root with no backend/ or frontend/ subprojects
  CHECK: node .unlazy/checks/structure.mjs
  EXPECT: STRUCTURE OK
  EVIDENCE: automatic-evidence=v1; definition-sha256=ad227a91c673ad11b8f47b2d46ffd6a20e0667015156cf32b4ad30af8294a6d7; exit=0; EXPECT=matched; output-sha256=f69a07d2b963d91847065596c332ed76df8c3146f3196508ae1bb9525df8e0a8; output-bytes=52; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=7234142c9476/43 entries

- [x] G2: Tailwind and its plugins match the npm latest release and every template class is valid and canonical for it
  CHECK: node .unlazy/checks/tailwind.mjs
  EXPECT: TAILWIND OK
  EVIDENCE: automatic-evidence=v1; definition-sha256=310db4d76637efb430d934e785cfb2f7b5af039c27e82706d25581f7ba73a565; exit=0; EXPECT=matched; output-sha256=b5ec7d8ee78c7fd3187a8becea09e772bb23a8c761efc275eaeec40ea0593f5f; output-bytes=214; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=7234142c9476/43 entries

- [x] G3: all frontend HTTP calls go through the shared api client with no Bearer/localStorage token or hardcoded host
  CHECK: node .unlazy/checks/hygiene.mjs
  EXPECT: HYGIENE OK
  EVIDENCE: automatic-evidence=v1; definition-sha256=443716f95ee4bd5326602868eff91febeb3c5313712aad66535578211e8be827; exit=0; EXPECT=matched; output-sha256=3072750cf2b23062d57bb5a3b74cb489b99c183671b9da8bdae3b2d1e6757d64; output-bytes=37; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=7234142c9476/43 entries

- [x] G4: every route resolves to an existing controller method
  CHECK: node .unlazy/checks/routes.mjs
  EXPECT: ROUTES OK
  EVIDENCE: automatic-evidence=v1; definition-sha256=505c00a5580421a2ee5d48ee5f603e2300c58e6fede791049a970157ab7cf728; exit=0; EXPECT=matched; output-sha256=398195dc267a281fec7ea75ec784b4f9e2597637af48f2b4ffcfe7cbf40d656f; output-bytes=55; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=7234142c9476/43 entries

- [x] G5: PHPUnit passes on PHP 8.6 with 100% method coverage of app/ and database/ and all PHP regression tests green
  CHECK: node .unlazy/checks/php-tests.mjs
  EXPECT: PHP TESTS OK
  EVIDENCE: automatic-evidence=v1; definition-sha256=7469dfe99146c560095e796da9889c8e6a76d7e71b0aec948deb01a7998ec979; exit=0; EXPECT=matched; output-sha256=a492e83e862349733f2c697dfd5db642e45224e80122fa65f9f48d486c3de8c8; output-bytes=109; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=7234142c9476/43 entries

- [x] G6: Vitest passes with every resources/js file at 100% function coverage and all JS regression tests green
  CHECK: node .unlazy/checks/js-tests.mjs
  EXPECT: JS TESTS OK
  EVIDENCE: automatic-evidence=v1; definition-sha256=dcade89ac2009920e4311cacb9cec3f1610352bd8e962667d359b4d3227188aa; exit=0; EXPECT=matched; output-sha256=232ff3979ad64fd651479fd9ef79e233041dea97cadc6cb5ddf12613b76353ef; output-bytes=127; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=7234142c9476/43 entries

- [x] G7: the production build succeeds without warnings and emits all three entry points
  CHECK: node .unlazy/checks/build.mjs
  EXPECT: BUILD OK
  EVIDENCE: automatic-evidence=v1; definition-sha256=0dfa09a0696ece9629bb196cfa787e2fdfcdf3e51098abfce6b05df429e8fe0c; exit=0; EXPECT=matched; output-sha256=f97140e4fb8c5251103bb83d300283c27f70149d3efef3df39a8b9dea619b2d2; output-bytes=29; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=7234142c9476/43 entries

- [x] G8: the live https://jobboard.test site passes the end-to-end smoke flow with real CSRF cookies
  CHECK: bash .unlazy/checks/live-smoke.sh
  EXPECT: LIVE SMOKE OK
  EVIDENCE: automatic-evidence=v1; definition-sha256=eef8003c2deb735b77937c1a47609aa9ed586e36c85a3994b0ceb49eb39bc3d8; exit=0; EXPECT=matched; output-sha256=62e921cbfb3706e97cf03f3fd30c9f1bdf82def1088191ddb634d6cb05bfe798; output-bytes=45; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=7234142c9476/43 entries

- [x] G9: pages render correctly after the Tailwind migration (browser screenshots of home, jobs, job detail, login, register, dashboard, chat, profile, candidate search reviewed)
  EVIDENCE: 2026-12-09 Chrome review at https://jobboard.test (viewport 2048 wide) of home, jobs, job detail (guest, seeker applied, seeker apply form), login, profile with skills and My Applications, employer dashboard, candidate search, candidate match (skills_count 2 cross-checked against /api/jobs/89/matches), resume alerts, chat (both sides), about, contact, 404. Role guard: seeker -> /employer/dashboard lands on /jobs; guest -> /login?redirect=/employer/dashboard and login returns there. Found F22-F24 and fixed them; re-checked after the fix: nav height 136px -> 88px (one line); /about footer bottom 1108 = viewport 1108; in the chat dialog elementFromPoint returns the textarea and the Send button, focus starts in the textarea; employer sent a message -> /chat?id=1, seeker saw it and replied (API shows both messages). The chat input and Send button are the topmost elements (elementFromPoint); the failed typed reply was a tool artifact (form_input sets value without an input event).

- [ ] G10: README-claimed features with no code path are reported to the user rather than silently built or dropped
  EVIDENCE: pending

## Bug inventory (each has a regression test listed in .unlazy/bugs-php.json or .unlazy/bugs-js.json)

Backend
- B1 `CompanyController` is empty while `GET/POST /api/companies`, `GET /api/companies/{slug}`, `PUT /api/companies/{id}` route to it (500).
- B2 `PUT /api/jobs/{id}` routes to a missing `JobController::update` (500).
- B3 `JobController::store` passes `company_name`/`skills` into `create()` (SQL error: no such column); `StoreJobRequest` merges a dead `slug`.
- B4 `JobController::destroy` crashes (500) for a user without a company.
- B5 `register` issues a token but never logs the user into the session, so the SPA is logged out right after registering.
- B6 `login` does not regenerate the session (session fixation).
- B7 `/api/user` does not load `skills`; the profile page shows none and saving wipes the seeker's existing skills.
- B8 Candidate search, candidate match and resume alerts have no role/ownership checks (a seeker can list every seeker's email; any employer can match any job).
- B9 "Boolean search" (`PHP AND Laravel`) promised by the UI is a plain substring match on name/email.
- B10 Candidate match returns `[]` for a job without skills but a paginator otherwise, and no job info (the UI then calls the slug endpoint with an id: 404).
- B11 Employers can apply to jobs and anyone can apply to closed jobs.
- B12 Starting a chat accepts any user id as the seeker and any job id.
- B13 The application email is indented, so Markdown renders it as a code block, and its button links to a non-existent SPA route.
- B14 Company factory creates companies owned by seekers; no factories for skills, applications, conversations, messages, alerts.
- B15 The SPA catch-all route rejects any path that merely starts with `api`, `sanctum`, `storage` or `up` (`/updates`, `/apiary` → 404).
- B16 `JobResource` lacks the ids, skills and company details the job page needs.

Frontend
- F1 The job details page is a placeholder: "View Details" leads nowhere and seekers have no way to apply.
- F2 Chat reads the current user from `localStorage` (never written): own messages render as the other person's and the counterpart is wrong.
- F3 Views bypass the api client with raw axios and send `Bearer null` tokens from `localStorage`.
- F4 Candidate match crashes (`candidates.length` of undefined) for a job without skills and fires a 404 request for the title.
- F5 Profile starts empty because `/api/user` had no skills (with B7).
- F6 Employer-only pages are reachable by seekers and just show errors.
- F7 Auth errors linger between attempts and non-validation failures (419/500) show nothing.
- F8 Skill search puts the raw query in the URL (`C#`, `C++`, `&` break it).
- F9 Seekers cannot see the applications they sent (the endpoint exists, no UI).
- F10 Employer dashboard uses a blocking `alert()` on failure and has no style for the `reviewed` status.
- F11 Invalid Tailwind classes: `ring-opacity-5` (removed in v4) and `prose` without the typography plugin; form inputs written for `@tailwindcss/forms` render borderless without it.

Found by the frontend pass (also with regression tests)
- F12 Found during the work: the api client forced 'Content-Type: application/json', which makes axios serialise FormData to JSON and drop the resume file; the default header is gone.
- F13 Found during the work: the SPA had no catch-all route, so unknown paths rendered an empty page; they now render a 404 page.
- F14 Found during the work: JobCard always appended '...' to the teaser and its group-hover title colour had no 'group' ancestor.
- F15 Found during the work: pressing Enter in the skill search submitted the whole job form; Enter now picks the first suggestion.
- F16 Found during the work: the home page and job list reused the page number of an earlier visit; both now always load page 1.
- F17 Found during the work: the debounced job filter update fired after leaving the page; it is cancelled on unmount.
- F18 Found during the work: 'Find Candidates' lived inside application rows, so jobs without applications had no way to their candidate matches; it is now on every job header.
- F19 Found during the work: a failed chat message was silently lost (input cleared, console only); the text is restored and an error shown.
- F20 Found during the work: the job form swallowed non-422 failures (403/500) with only a console log; they are shown above the form.
- F21 Found during the work: resume alerts set a load error that the template never displayed.

Found by the browser review (G9)
- F22 The dashboard's chat dialog panel paints under its overlay: in Tailwind v4 the bare `transform` utility no longer creates a stacking context, so the overlay covers the panel and swallows every click.
- F23 The desktop header wraps for employers: Log out and Post a Job break over several lines at common widths.
- F24 The footer does not sit at the bottom of short pages; the page background shows below it.

## macOS disk cleanup on 2026-12-09

The requested safe cleanup removed npm downloads, unreferenced pnpm packages, and Cargo's intermediate debug artifacts. Free space on the Data volume rose from 119 MiB to 69.8 GiB. The local site returned HTTP 200 and SQLite's read-only `quick_check` returned `ok`. Cargo will rebuild the debug cache as needed. [Acceptance criteria and verification](.unlazy/disk-cleanup-2026-12-09/GATES.md)
