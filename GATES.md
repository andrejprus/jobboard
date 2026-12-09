# Gates: jobboard — one project, latest Tailwind, full tests, bugs fixed

OWNS: app/**, bootstrap/**, config/**, database/**, routes/**, resources/**, tests/**, public/vite.svg, package.json, package-lock.json, composer.json, composer.lock, phpunit.xml, vite.config.js, vitest.config.js, README.md, GATES.md, .unlazy/**

Scope: the jobboard app is a single Laravel 13 + Vue project at the repository root, uses the latest Tailwind with every template migrated, every function in app/, database/ and resources/js is executed by a passing test, every bug found in the audit (inventory below, mirrored in .unlazy/bugs-php.json and .unlazy/bugs-js.json) is fixed with a regression test, and the live EnvKit site works end to end.

- [ ] G0: this ledger states outcomes that can fail
  CHECK: node /Users/a/.claude/skills/unlazy/scripts/gate-lint.mjs GATES.md
  EXPECT: LINT OK
  EVIDENCE: pending

- [ ] G1: the app is one project at the root with no backend/ or frontend/ subprojects
  CHECK: node .unlazy/checks/structure.mjs
  EXPECT: STRUCTURE OK
  EVIDENCE: pending

- [ ] G2: Tailwind and its plugins match the npm latest release and every template class is valid and canonical for it
  CHECK: node .unlazy/checks/tailwind.mjs
  EXPECT: TAILWIND OK
  EVIDENCE: pending

- [ ] G3: all frontend HTTP calls go through the shared api client with no Bearer/localStorage token or hardcoded host
  CHECK: node .unlazy/checks/hygiene.mjs
  EXPECT: HYGIENE OK
  EVIDENCE: pending

- [ ] G4: every route resolves to an existing controller method
  CHECK: node .unlazy/checks/routes.mjs
  EXPECT: ROUTES OK
  EVIDENCE: pending

- [ ] G5: PHPUnit passes on PHP 8.6 with 100% method coverage of app/ and database/ and all PHP regression tests green
  CHECK: node .unlazy/checks/php-tests.mjs
  EXPECT: PHP TESTS OK
  EVIDENCE: pending

- [ ] G6: Vitest passes with every resources/js file at 100% function coverage and all JS regression tests green
  CHECK: node .unlazy/checks/js-tests.mjs
  EXPECT: JS TESTS OK
  EVIDENCE: pending

- [ ] G7: the production build succeeds without warnings and emits all three entry points
  CHECK: node .unlazy/checks/build.mjs
  EXPECT: BUILD OK
  EVIDENCE: pending

- [ ] G8: the live https://jobboard.test site passes the end-to-end smoke flow with real CSRF cookies
  CHECK: bash .unlazy/checks/live-smoke.sh
  EXPECT: LIVE SMOKE OK
  EVIDENCE: pending

- [ ] G9: pages render correctly after the Tailwind migration (browser screenshots of home, jobs, job detail, login, register, dashboard, chat, profile, candidate search reviewed)
  EVIDENCE: pending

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
