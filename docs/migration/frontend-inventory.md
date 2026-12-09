# Frontend / UX problem inventory (P0-D)

Read-only audit of the Vue SPA as it exists in the working tree. Snapshot: `main` at `c5c3f6b`, 2026-12-09.
Companion files: `feature-gap-matrix.md` (what to build, backend and frontend), `frontend-routes-map.md` (routes and endpoints).
Hardcoded user-facing strings are NOT listed here: see `strings-inventory.md` (owned by another agent).

## How to read this file

- IDs are stable (`FE-001` ...). Line numbers are 1-based and were read from the files, not recalled.
- Severity: **B** = blocks the redesign or is a security/privacy defect; **H** = high user impact or a rebuild driver; **M** = medium; **L** = low/cosmetic.
- "Fix / stage" is keyed to the owner's section numbers (S9..S42), the tiers T1/T2/T3 defined in `feature-gap-matrix.md`, and the foundations F1..F8 defined there. It deliberately does not cite `plan.md` stage numbers.
- Tag **(static)** = derived from reading the code and class names; NOT rendered in a browser. Mobile, overflow and layout findings are all static. Nothing here was measured in a running browser.
- Contrast ratios were computed from the Tailwind 4.3.5 oklch palette in `node_modules/tailwindcss/theme.css` and the project's `--color-primary-*` hex values (`resources/css/tailwind.css:19-29`) using the WCAG 2.x relative-luminance formula.
- Tailwind compile facts were obtained by compiling candidates through the project's own design system (`__unstable__loadDesignSystem` + `candidatesToCss`, the same API `tests/js/source-hygiene.test.js:56` uses).

## 0. Snapshot facts

| Fact | Value | Evidence |
|---|---|---|
| SPA source | 15 views, 5 components (`JobCard`, `JobFilters`, `Footer`, `SkillPicker`, `StatusBadge`), 2 Pinia stores (`auth`, `job`), 1 axios client, 1 router (`router/index.js` + `router/redirect.js`), 0 composables, 0 layouts, 0 TypeScript | `resources/js/**` (28 files incl. one PNG) |
| Orphans | None. Every file under `resources/js` is reachable from `app.js` or the router (import graph checked by script). | |
| Package usage | All 20 `package.json` entries (6 runtime, 13 dev, 1 optional) are referenced. `concurrently` and `@laravel/multiplex` are used by `php artisan dev` (`vendor/laravel/framework/src/Illuminate/Foundation/Console/DevCommand.php:65,137`); `jsdom` and `@vitest/coverage-v8` by `vitest.config.js:15,24`; `sass-embedded` by Vite for `.scss`. Nothing can be dropped as unused; `lodash` (one `debounce`), `@tailwindcss/typography` (one `prose`) and `@heroicons/vue` (3 icons) are used for almost nothing. | script + grep |
| Safe patterns found | no `v-html`, no inline `style=`, no `localStorage`/`sessionStorage`, no bearer token in the SPA, `safeRedirect()` guards open redirects (`router/redirect.js:3-8`), cookie auth only, all axios use funnelled through `services/api.js` | greps |
| Existing bundle (the `public/build` from 11:04 today; perf agent owns detail) | `app-893kPXAu.js` 181,050 B (66,340 B gzip), `tailwind-D5LwdM2O.css` 76,874 B (13,087 B gzip), `app-D3EoEp39.css` 90 B (the whole SCSS output), `hero_background-CjBKTPul.png` 489,047 B, 14 route chunks of 0.5 to 10 KB | `public/build/assets` |
| JS tests | 16 test files plus 2 helpers (`helpers.js`, `setup.js`) under `tests/js`, about 166 `it(`/`test(` lines (~2,558 lines in total), tied to current markup (`data-test` x39 in templates) and to `tests/js/source-hygiene.test.js` rules (no axios outside `api.js`, no `localStorage`, no `alert()`). A component rebuild invalidates most view tests. | `tests/js/**` |
| `public/` | stock Laravel `index.php` and `.htaccess` (nothing non-standard); `favicon.ico` 0 bytes, `vite.svg` is the favicon, `robots.txt` is `User-agent: *` / `Disallow:` only, `storage` symlink to `storage/app/public`, `hot` is the running Vite dev server (`http://[::1]:5174`), `build/` is a gitignored build from 11:04 | `public/*` |
| Tooling absent | no ESLint, Prettier, `jsconfig.json`/`tsconfig.json`, Playwright, axe, Storybook, TanStack, reka-ui, vee-validate, zod, Tiptap, vue-sonner, i18n library (none in `package.json`, no config files at repo root) | `package.json`, `ls -a` |
| Seed data now in `database/database.sqlite` | 32 users (21 employer, 11 seeker), 21 companies (0 with a logo), 89 job listings (all `active`, locations like "East Angelitachester, WV", salaries like "$59k - $191k", plain-text descriptions 289-613 chars), 3 applications (all `pending`), 15 skills, 8 categories, 5 job types (incl. "Remote"), 1 conversation, 2 messages, 0 resume alerts, 36 `skill_user`, 219 `job_skill` | read-only `sqlite3 -readonly` |

## 1. App shell, layout, navigation

| ID | Sev | Where | Problem | Fix / stage |
|---|---|---|---|---|
| FE-001 | H | `App.vue:27-123`, `router/index.js:8-93` | One monolithic shell for every audience. No Public/Auth/Candidate/Employer/Admin/Error layouts; routes are a flat list with `meta` flags; views render their own page chrome. | S9: layouts + route tree (see `frontend-routes-map.md`), T1 |
| FE-002 | H | `App.vue:19-24`, `55-70`, `100-112` | Navigation is hardcoded three times: a 4-item array (19-24), the desktop account links (55-70) and the mobile account links (100-112), each repeating the same `v-if="authStore.user?.role === 'employer'"` checks (67-68, 110-111). | S9: one central nav config keyed by role, rendered by desktop bar, mobile sheet, user menu and footer, T1 |
| FE-003 | H | `App.vue:39-41`, `73-76`, `81` | Mobile menu is a `v-show` div with `role="dialog" aria-modal="true"` but no focus trap, no Esc handling, no focus return, no scroll lock; the hamburger has no `aria-expanded`/`aria-controls`; the "backdrop" (75) is an empty transparent `fixed inset-0 z-10` div with no click handler and no colour. `aria-modal` on a non-modal widget is misleading to screen readers. | S9/S33: reka-ui Dialog (sheet) with managed focus, T1 |
| FE-004 | M | `App.vue:32`, `44-70` (static) | `whitespace-nowrap` is applied to the whole `<nav>`. For an employer the bar holds 4 nav links + user icon + Profile, Messages, Dashboard, Post a Job, Log out (10 items) between `lg` (1024px) and `xl` (1280px); the name only appears from `xl` (63). Crowding or horizontal overflow at 1024-1280px is likely but inferred from the code, not observed. | S9/S32: user dropdown menu (reka-ui) + role nav config, T1 |
| FE-005 | M | `HomeView.vue:23`, `App.vue:119` | Nested `<main>`: HomeView renders its own `<main>` inside the shell's `<main class="grow">` (invalid HTML, duplicate landmark). | S9/S33: layouts own the single `<main id="main">`, T1 |
| FE-006 | M | whole app (greps: no `skip`, no `aria-live`, no `document.title`) | No skip link; no route announcer; no focus management on navigation; browser tab title is constant (`resources/views/app.blade.php:7`) on every route; `scrollBehavior` only restores scroll (`router/index.js:114-116`). | S33/S37: route meta title + announcer + skip link, T1 |
| FE-007 | M | `router/index.js:96-112`, `App.vue:55-59` (static, likely) | The guard awaits `GET /api/user` before the first navigation completes (100), but the header is rendered immediately with `isAuthenticated=false`, so a logged-in user probably sees the guest header ("Log in / Register") until the request returns. No skeleton or auth-ready gate. | S9/S30: layout waits on `authStore.loaded` or shows a header skeleton, T1 |
| FE-008 | M | `router/index.js:105-107`, `router/redirect.js:3`, `Auth/LoginView.vue:25`, `Auth/RegisterView.vue:28` | Wrong role is silently bounced to `/jobs` with no explanation (no 403 page). After login/register everybody lands on `/jobs` (the default in `safeRedirect`), including employers (their dashboard is `/employer/dashboard`). | S38 (403 page), S9 (role home), T1 |
| FE-009 | H | `routes/web.php:8`, `router/index.js:88-92`, `Jobs/JobShow.vue:117-121` | Soft 404s: Laravel serves the SPA shell with HTTP 200 for every path except `api`, `sanctum`, `storage`, `up`; unknown URLs and unknown job slugs render "not found" content client-side with a 200. Crawlers and link checkers cannot tell. Blade SEO/legal/error routes must be registered BEFORE this catch-all. | S37/S38: Blade routes first, real 404 status, T2 |
| FE-010 | M | `services/api.js:8-16` | The axios instance has no interceptors and no `timeout`. A 401/419 after the session expires leaves the store believing the user is logged in; 429, 5xx and offline are handled ad hoc per view; a stalled request spins forever. | S30/S15: interceptor (401 to login with `?redirect`, 419 refresh CSRF, 429 retry-after, network/offline banner) + timeout, T1 |
| FE-011 | L | `components/layout/Footer.vue:3-4`, `18-27` | Footer: 4 links only, no legal links, GitHub link is `href="#"` (20), year hardcoded in the copyright line (27), `columns-2 sm:flex sm:space-x-12` layout hack (4), inline SVG icon (22-24). | S9/S38: real footer (about, contact, help, privacy, terms, cookies, accessibility, language), T1 |
| FE-012 | M | `resources/views/app.blade.php:4-9` | The only HTML document: favicon is `/vite.svg` (the Vite logo) (5), `public/favicon.ico` is 0 bytes, no meta description/OG/canonical/theme-color/manifest link, no `<noscript>`, no font preload, two CSS entries via `@vite` (8). | S36/S37: SEO head partial, manifest, favicon set, T2 |

## 2. Stub, fake, dead and placeholder content

| ID | Sev | Where | Problem | Fix / stage |
|---|---|---|---|---|
| FE-020 | H | `views/AboutView.vue:9` | Page text literally says "This is a placeholder for the About Us page content." | S38 (static info pages), T1 |
| FE-021 | H | `views/ContactView.vue:12-16`, `22-26` | Contact form is fake: `submitForm` only `console.log`s and flips `submitted`; the success text promises "We'll get back to you". No route, table or mail exists. Users believe they contacted support. | S38: Contact form + `contact_messages` + rate limit + mail, T2 |
| FE-022 | H | `views/HomeView.vue:13-19`, `55-65` | "Trusted by the world's most innovative teams" shows 5 invented companies with logos hot-linked from `ui-avatars.com`. Fabricated social proof plus a third-party request (IP leak) on every home view. | S10: companies strip from real data only (21 companies, none has a logo), T1 |
| FE-023 | M | `views/HomeView.vue:5`, `25-37` | Hero: `py-32 sm:py-48 lg:py-56` plus `pt-14` gives a very tall empty hero; the background is a 1024x1024 JPEG named `.png`, 489,047 B, stretched full width at `opacity-20` (26) with `alt="Office background"` for a decorative image. No search form in the hero. | S10: search-first hero (q, location, category, type, work mode), optimized image or CSS, T1 |
| FE-024 | M | `views/HomeView.vue:11`, `44`, `46-48` | Featured jobs: no loading, error or empty state (store `loading`/`error` ignored); while loading it shows stale `jobStore.jobs` from a previous filtered `/jobs` visit (same store as JobIndex); copy says "hand-picked" but the data is just the newest 8; `gap-y-20` (46) is 80px between cards. | S10/S30, T1 |
| FE-025 | M | `views/Auth/LoginView.vue:64`, `80` | "Forgot password?" is a dead `href="#"`; the register link says "Start a 14 day free trial" (wrong product). `password_reset_tokens` exists (`database/migrations/0001_01_01_000000_create_users_table.php:25-29`) but no reset route/controller. | S15: ForgotPassword/ResetPassword, T1 |
| FE-026 | H | `views/Auth/RegisterView.vue:17`, `59`, `80`, `86-90` | Register: `role` defaults to `employer` with the comment "for demo purposes"; role is a `<select>` rather than separate seeker/employer flows; single `name` field; no strength meter or show/hide; backend min is 8 (`app/Http/Controllers/Api/AuthController.php:23`) vs the requested 12; no terms/privacy consent; `autocomplete` missing on name and confirm fields (only 66, 73 have it); email verification not implemented although `users.email_verified_at` exists (`User.php:48`). | S15: separate seeker/employer registration, strength meter, min 12, verification (T1 reset, T2 verification) |
| FE-027 | M | `views/Seeker/Profile.vue:63-123` | "My Profile" holds only account text, a skills editor and an applications list; it also serves employers (69-77: four employer links). No avatar, headline, experience, education, resumes, settings. Role-conflated page. | S16-18, S21, T2 |
| FE-028 | H | `routes/api.php:21-22`, `43-47`; `router/index.js` | Backend endpoints with no screen: `GET /companies`, `GET /companies/{slug}`, `POST /companies`, `PUT /companies/{id}`, `PUT /jobs/{id}`, `DELETE /jobs/{id}`, `POST /skills`. No company page/edit (company name and logo are not links, `components/job/JobCard.vue:27-34`, `Jobs/JobShow.vue:135-140`), no job edit/close/delete UI, no way to create a skill from the picker. | S22, S14, T1 |
| FE-029 | H | `components/StatusBadge.vue:12-17`; grep of `app/`, `routes/`, factories, seeders | Application statuses `reviewed`, `rejected`, `hired` are rendered but can never be set: no endpoint, factory or seeder assigns anything but `pending`. The employer cannot progress an application. | S25: status transition endpoint + history, T2 |
| FE-030 | M | `views/Employer/ResumeAlerts.vue:26-41`; grep `ResumeAlert` in `app/` | Resume alerts can be created, listed and deleted but nothing ever evaluates them (only the controller and model reference `ResumeAlert`); no notification or email results. A feature that does nothing. | S28/S24: evaluator job + notification, or remove, T2 |
| FE-031 | M | `views/Employer/CandidateSearch.vue:65-88`, `views/Employer/CandidateMatch.vue:47-70` | Candidate rows are dead ends: no link to a candidate page, no message/invite/save button (chat can only start from an application row, `EmployerDashboard.vue:127`). The row markup is copy-pasted between the two views. Rows show the candidate's email (78 / 60) because `CandidateController::index` returns whole `User` models (`app/Http/Controllers/Api/CandidateController.php:25,43`): no privacy controls. | S24: `CandidateCard`, privacy-aware resource, T1 (card) / T2 (privacy, save, invite) |
| FE-032 | M | `views/Employer/CandidateSearch.vue:21`, `app/Http/Controllers/Api/CandidateController.php:43`, `views/Employer/CandidateMatch.vue:45` | The API paginates 15 per page but the SPA reads only `response.data.data` of page 1; there is no pager. CandidateMatch only says "Showing the top 15 of N". Candidates beyond 15 are unreachable. | S24/S34: server pagination, T1 |
| FE-033 | M | `views/Employer/EmployerDashboard.vue:96-145`, `app/Http/Controllers/Api/ApplicationController.php:29-35` | "Dashboard" is a nested list of all jobs with all applications, unpaginated (`->get()`), no counts, no status filter, no status change, no job actions (create/edit/duplicate/pause/close/archive), no interviews, no chart. | S23, S34, T1 (jobs table) / T3 (charts) |
| FE-034 | B | `app/Http/Controllers/Api/ApplicationController.php:75`, `views/Employer/EmployerDashboard.vue:130`, `public/storage` symlink | Resumes are publicly reachable: stored on the `public` disk (`store('resumes','public')`) and opened via `'/storage/' + application.resume_path`; the symlink serves them with no authentication (3 real PDFs sit in `storage/app/public/resumes/`). Anyone with a URL can download a resume. | S19/S20: private disk + authorized download endpoint, T1 (security) |
| FE-035 | M | `views/Jobs/JobCreate.vue:13-21`, `91-96`, `103`, `115`, `73` | Job form: 7 fields only (`salary_range` free text, `location` free text, plain textarea); `company_name` silently renames the employer's company on submit (`app/Http/Controllers/Api/JobController.php:53-58`); the two selects carry `sm:max-w-xs` so they are narrower than the inputs in the same grid; the page title is an `h2` with no `h1` (73); `jobStore.error` is set but the view uses its own `submitError` (duplicate error state); no edit/duplicate/draft. | S14 (T1 edit/close on existing fields, T2 extended form, Tiptap, autosave) |
| FE-036 | H | `views/Jobs/JobShow.vue:110`, `128-172`, `173-231`, `151-153` | Job detail lacks most of S13: breadcrumb is a single "Back to jobs" link (110); no share/copy link/favorite/report/similar jobs; the apply card is in the second grid column so on mobile it falls below the whole description (128-231), with no sticky apply bar; the date shown is the server's "2 days ago" string (`app/Http/Resources/JobResource.php:29`) inside `<time datetime>` (152), not localizable. | S13, S12, T1 |
| FE-037 | H | `views/Jobs/JobIndex.vue:8-23`, `27`, `38-45`, `61-79`; `components/job/JobFilters.vue:9`, `50-93` | Search page: only 3 filters (search, category, type) versus the ~27 requested; filter and page state are local, not in the URL, so back/refresh/share lose them; no sort, no result count, no clear/reset, no chips, no drawer for mobile; Previous/Next only (no page numbers, no `nav`, no `aria-current`); the loading spinner replaces the list (layout shift); the error block has no retry and no `role="alert"` (43); `h1` then card `h3` skips `h2`. | S11: URL-synced filters, TanStack Query, T1 (core) / T2 (27 filters) |
| FE-038 | M | `views/Jobs/JobIndex.vue:27`, `views/Jobs/JobShow.vue:108`, `App.vue:28` | `min-h-screen` is applied inside `<main>` of a flex column that already has a header and footer: the page is always taller than the viewport (extra scroll) (static). Two greys collide: the shell is `bg-slate-50`, these pages are `bg-gray-50`. | DS/F1 layout rules, T1 |
| FE-039 | M | `stores/job.js:20-41`, `21`, `44`, `62` | Out-of-order responses: `fetchJobs` has no cancellation or latest-wins guard, so fast typing can show results of an older query. `loading`/`error` are one pair shared by list, detail and create; `jobs` is shared between HomeView and JobIndex. | F4: TanStack Query (per-query state, cancellation), T1 |
| FE-040 | H | `views/ChatView.vue:91`, `94`, `105-108`, `175-178`, `35-50`, `158`, `161`, `26` (static) | Chat: fixed `w-1/3` list with `h-[calc(100vh-120px)]` (a magic header height) and no single-pane mobile mode, so at 320px the list is about 106px wide; conversation rows are `<li @click>` (not focusable, no keyboard); no polling or push (grep: no timer/Echo) so new messages appear only after reload or send; the Send button is never disabled (double send); `selectConversation` writes `messages.value` without checking that the conversation is still active (switching quickly can show the previous thread); bubble `max-w-xs` (320px) regardless of pane width; `text-[10px]` timestamps; time-only (no date grouping); no unread counters although `messages.read_at` exists (`database/migrations/2026_02_16_103000_create_chat_tables.php:26`); new messages are not announced (no `role="log"`/`aria-live`). | S27, T1 (responsive + a11y + polling) / T2 (unread, attachments) |
| FE-041 | M | `views/Employer/EmployerDashboard.vue:77-175`, `150-152`, `27-28` | The only modal is hand-rolled: Esc is bound on the container, initial focus is set with `nextTick`, but there is no focus trap, no focus return and no scroll lock; the template has two root nodes (page + modal). | F2: reka-ui Dialog, T1 |
| FE-042 | M | `components/SkillPicker.vue:90-102`, `109` | Autocomplete: `role="listbox"` contains `<button>`s inside `<li>` (not `option`s); no `combobox` role, `aria-expanded`, `aria-activedescendant` or arrow-key navigation; results and "No skills match" are not announced; hover colour is indigo while the rest of the app is primary; the remove "x" is a glyph button with no padding (target far below 24x24 CSS px, WCAG 2.5.8); the search has no loading indicator. | F2: reka-ui Combobox/TagsInput, T1 |
| FE-043 | M | `components/job/JobFilters.vue:28-30` | A failed `/categories` or `/job-types` call is only `console.error`ed: the user sees empty dropdowns with no message. | S30, T1 |
| FE-044 | L | `views/Employer/ResumeAlerts.vue:44` | The one blocking `window.confirm('Delete this alert?')`; no success feedback after create or delete. | F2/S30: AlertDialog + toast, T1 |
| FE-045 | M | `views/Seeker/Profile.vue:33`, `48` | Profile re-calls `authStore.fetchUser()` although the router guard already did (`router/index.js:100`), and writes `authStore.user = {...}` directly from a component; skills live both in `selectedSkills` and `authStore.user.skills`. | F4: single source of truth, T1 |
| FE-046 | M | `views/Jobs/JobShow.vue:46-54`, `views/Seeker/Profile.vue:18-29` | `GET /seeker/applications` (the whole list) is fetched in JobShow just to find one job's application, and again in Profile; no shared cache; a failure in JobShow is only `console.error` (52). | F4 + backend `applied` flag on the job resource, T1 |
| FE-047 | L | `views/Jobs/JobShow.vue:229-230`, `views/Auth/LoginView.vue:80` | Copy/flow oddities: employers see "Employer accounts cannot apply to jobs." with no guidance; the login page links to "Start a 14 day free trial". (Text content is tracked in `strings-inventory.md`.) | S15/S13, T1 |

## 3. Duplicated visual components and the values actually used

Row lists were generated by script from the templates (tag + `class` attribute + start line), then clustered by hand.

### 3.1 Text inputs / selects / textareas: 4 styling families (+ the file input), 12 distinct class strings, 28 controls

| Family | Pattern | Where (file:line) |
|---|---|---|
| A: Tailwind-UI "ring" | `border-0 py-1.5 ring-1 ring-inset ring-gray-300 focus:ring-2 focus:ring-inset focus:ring-primary-600 sm:text-sm sm:leading-6`, `px-2` | `Auth/LoginView.vue:56`, `68`; `Auth/RegisterView.vue:59`, `66`, `73`, `80` |
| A | same with `px-3` | `components/SkillPicker.vue:90`; `Jobs/JobCreate.vue:84`, `93`, `128`, `137`, `146` (textarea) |
| A (select, no placeholder colour, `sm:max-w-xs`) | | `Jobs/JobCreate.vue:103`, `115` |
| A (select, `pr-10`, no shadow, focus ring not inset) | | `Auth/RegisterView.vue:87` |
| B: forms-plugin border, primary focus | `rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 sm:text-sm` + `py-2 px-3 border` | `components/job/JobFilters.vue:55`, `67`, `82` |
| B | same + `border p-2` | `ContactView.vue:32`, `39`, `46` |
| B | same, no padding/border utility | `Jobs/JobShow.vue:218` |
| C: indigo focus | `focus:ring-indigo-500 focus:border-indigo-500` | `ChatView.vue:173`; `Employer/CandidateSearch.vue:42`; `Employer/EmployerDashboard.vue:160` |
| D: no focus colour (plugin default) | `mt-1 block w-full shadow-sm sm:text-sm border-gray-300 rounded-md` | `Employer/ResumeAlerts.vue:68`, `75` |
| E: file input | `file:` utilities | `Jobs/JobShow.vue:211` |

Consequences: three different paddings and heights for the same control; the ring families draw the border as a `box-shadow` (invisible in forced-colors / Windows High Contrast); family A fights `@tailwindcss/forms` (`resources/css/tailwind.css:8`) with `border-0`; the v3-compat base rule `*{border-color: gray-200}` (`tailwind.css:38-45`) changes the plugin's border colour. See FE-060, FE-061, FE-070. **Fix:** one `Input`/`Select`/`Textarea`/`FormField` family (S29, F2, T1).

### 3.2 Buttons: 14 primary uses in 11 distinct class strings (6 visual groups), 4 secondary variants, 4 text-button styles

| Variant | Differences | Where |
|---|---|---|
| P1 primary, semibold, focus-visible outline | `px-3 py-1.5 leading-6`; `px-3 py-2` | `Auth/LoginView.vue:73`, `Auth/RegisterView.vue:95`, `Jobs/JobCreate.vue:159` |
| P2 primary, semibold, `px-3.5 py-2.5` | with focus-visible / without any focus style | `HomeView.vue:32` / `NotFoundView.vue:7` |
| P3 primary, semibold, no focus classes | `px-3 py-2` | `App.vue:57`, `68` (links), `Jobs/JobShow.vue:223-224` |
| P4 primary, `font-medium`, `border-transparent`, `hover:bg-primary-700`, ring focus | `w-full py-2 px-4` | `ContactView.vue:51` |
| P5 INDIGO, `font-medium`, `py-2 px-4`, `hover:bg-indigo-700`, ring offset focus | | `ChatView.vue:175`, `Employer/CandidateSearch.vue:53`, `Employer/ResumeAlerts.vue:81`, `Seeker/Profile.vue:90` |
| P6 INDIGO modal action | `text-base` (16px) on mobile, `sm:text-sm`, `disabled:opacity-50` | `Employer/EmployerDashboard.vue:165` |
| Secondary S1 `ring-1 ring-inset ring-gray-300` | | `Jobs/JobCreate.vue:158` (link), `Jobs/JobShow.vue:125` |
| Secondary S2 `border border-gray-300 shadow-sm` | modal Cancel | `Employer/EmployerDashboard.vue:168` |
| Secondary S3 bare `border rounded-md hover:bg-gray-50` (no focus, no shadow) | pagination | `Jobs/JobIndex.vue:62`, `72` |
| Text buttons | indigo link-style; red link-style; green underline; logout | `Employer/EmployerDashboard.vue:127`; `Employer/ResumeAlerts.vue:100`; `ContactView.vue:25`; `App.vue:69`, `112` |
| Icon-only buttons | `-m-2.5 p-2.5` | `App.vue:39`, `81` |

`disabled:opacity-50` is the only disabled style and no button shows a spinner or changes label while busy except JobShow (`225`). Hover state `hover:bg-primary-500` with white text fails contrast (FE-071). **Fix:** one `Button` (variants, sizes, loading, icon slots), S29/F2, T1.

### 3.3 Cards / panels: 6 recipes

| Recipe | Where |
|---|---|
| `bg-white rounded-lg shadow-sm border border-slate-100 p-6` (+ `hover:shadow-md`) | `components/job/JobCard.vue:19`; `Jobs/JobShow.vue:131`, `156`, `173`, `233` (`p-8` at 117) |
| `bg-white p-6 shadow-sm rounded-lg border border-gray-100` | `Jobs/JobCreate.vue:77`; `ContactView.vue:28` (`p-8`) |
| `bg-white p-4 rounded-lg shadow-sm border border-gray-200` | `components/job/JobFilters.vue:50` |
| `bg-white shadow overflow-hidden sm:rounded-lg` (no border, rounded only from 640px) | `ChatView.vue:92`, `Employer/EmployerDashboard.vue:91`, `96`, `Employer/CandidateSearch.vue:37`, `Employer/ResumeAlerts.vue:62`, `Seeker/Profile.vue:66`, `81`, `96` |
| same with `sm:rounded-md` | `Employer/CandidateMatch.vue:44`, `Employer/CandidateSearch.vue:63`, `Employer/ResumeAlerts.vue:92` |
| `shadow-xl` modal panel; `shadow-lg ring-black/5` popover | `Employer/EmployerDashboard.vue:155`; `components/SkillPicker.vue:94` |

### 3.4 Badges / chips / avatars: 6 recipes

| Recipe | Where |
|---|---|
| `px-2 text-xs leading-5 font-semibold rounded-full` + status colours (yellow/blue/red/green 100/800) | `components/StatusBadge.vue:23` |
| same shape, `bg-green-100 text-green-800` hand-copied | `Employer/CandidateSearch.vue:70`, `Employer/CandidateMatch.vue:52` |
| `px-2.5 py-0.5 text-xs font-medium rounded-full` slate/blue/green/purple/red 50/700-800 | `components/job/JobCard.vue:38`, `41`, `44`; `Jobs/JobShow.vue:144-148` |
| `bg-indigo-100 text-indigo-800` skill chip with remove button | `components/SkillPicker.vue:106`; `Jobs/JobShow.vue:163` (no remove) |
| `rounded` (not full) `bg-gray-100 text-gray-800` skill chip | `Employer/CandidateSearch.vue:83`, `Employer/CandidateMatch.vue:65` |
| Avatar circles: `h-12 w-12` image or primary-100 initial; `h-16 w-16`; indigo-500 initial `h-10`/`h-8` | `components/job/JobCard.vue:30-34`; `Jobs/JobShow.vue:137-140`; `ChatView.vue:111`, `138` |

### 3.5 Feedback surfaces: 6 error-box recipes, 3 loading patterns, 7 ad hoc empty states

- Error recipes: `bg-red-50 text-red-500 p-3 rounded` (`Auth/LoginView.vue:43`, `47`; `Auth/RegisterView.vue:46`, `50`), `rounded-md bg-red-50 p-3 text-red-700` (`Jobs/JobCreate.vue:78`, `Jobs/JobShow.vue:207`), `bg-red-50 border border-red-200 rounded-md p-6` (`Jobs/JobShow.vue:123`), bare `text-red-600` paragraphs (`ChatView.vue:100`, `153`, `171`; `Employer/*`; `Seeker/Profile.vue:85`, `100`), bare `text-red-500` (`Jobs/JobIndex.vue:43`), field errors `mt-1`/`mt-2 text-sm text-red-600` (`Jobs/JobCreate.vue:85-154`, `Employer/ResumeAlerts.vue:71`, `78`).
- Loading: identical copy-pasted CSS spinner (`Jobs/JobIndex.vue:39`, `Jobs/JobShow.vue:113`; no `role="status"`), plain text "Loading..." (`Employer/EmployerDashboard.vue:87`, `Employer/CandidateSearch.vue:59`, `Employer/CandidateMatch.vue:40`, `Employer/ResumeAlerts.vue:90`, `Seeker/Profile.vue:99`, `ChatView.vue:99`, `152`), nothing (`HomeView.vue`).
- Empty states: `Jobs/JobIndex.vue:56`, `Employer/EmployerDashboard.vue:91`, `141`, `Employer/CandidateSearch.vue:90`, `Employer/CandidateMatch.vue:72`, `Employer/ResumeAlerts.vue:91`, `Seeker/Profile.vue:101`, `ChatView.vue:101`, `182`.
- Success feedback: only `Seeker/Profile.vue:84` (`role="status"`, never dismissed), `ContactView.vue:22-26` (fake) and the applied panel `Jobs/JobShow.vue:196`. No toasts anywhere.

**Fix:** `Alert`, `Spinner`/`Skeleton`, `EmptyState`, `ErrorState`, vue-sonner `Toaster` (S30, F2, T1).

### 3.6 Page containers and headings

- Containers: `max-w-7xl mx-auto py-6 sm:px-6 lg:px-8` with no base `px` on 6 pages (`ChatView.vue:91`, `Employer/EmployerDashboard.vue:78`, `Employer/CandidateSearch.vue:34`, `Employer/CandidateMatch.vue:33`, `Employer/ResumeAlerts.vue:58`, `Seeker/Profile.vue:63`): at <640px the `h1` and plain text touch the screen edge (static); `max-w-7xl px-4 sm:px-6 lg:px-8` (`Jobs/JobIndex.vue:28`); `max-w-5xl` (`Jobs/JobShow.vue:109`); `max-w-2xl py-12 px-4` (`Jobs/JobCreate.vue:70`); `max-w-xl` (`ContactView.vue:20`); `max-w-3xl` (`AboutView.vue:2`, `NotFoundView.vue:2`); auth `px-6 py-12 lg:px-8` (`Auth/LoginView.vue:35`). Seven different page-width/padding recipes.
- Page titles: `text-3xl font-bold` (Employer pages, Profile, JobIndex, Contact, About, JobShow), `text-4xl sm:text-6xl tracking-tight` (`HomeView.vue:29`), `text-3xl sm:text-5xl` (`NotFoundView.vue:4`), `text-2xl font-bold leading-9 tracking-tight` as an `h2` (`Auth/LoginView.vue:37`, `Auth/RegisterView.vue:40`), `text-2xl sm:text-3xl` as an `h2` with `sm:truncate` (`Jobs/JobCreate.vue:73`). Section titles: `text-lg font-semibold` (JobShow) vs `text-lg font-medium` (Profile, ResumeAlerts) vs `text-3xl sm:text-4xl` (Home).
- `Auth/LoginView.vue:37`, `Auth/RegisterView.vue:40`, `Jobs/JobCreate.vue:73` have no `h1`; `Jobs/JobIndex.vue:32`→`components/job/JobCard.vue:22` and `Employer/EmployerDashboard.vue:80`→`99` jump from `h1` to `h3`.

## 4. Inconsistent tokens: the actual values found

| Dimension | Values in use (count = class occurrences in `resources/js`) |
|---|---|
| Brand colour | `primary-*` (blue, `#2563eb` base; defined at `resources/css/tailwind.css:19-29`) on 58 lines in 12 files; `indigo-*` (`#4f39f6` base) on 35 lines in 8 files (`ChatView.vue` 7, `Seeker/Profile.vue` 7, `Employer/EmployerDashboard.vue` 11, `components/SkillPicker.vue` 3, `Employer/CandidateSearch.vue` 3, `Employer/CandidateMatch.vue` 2, `Employer/ResumeAlerts.vue` 1, `Jobs/JobShow.vue` 1); plus stray `blue-*` chips (JobCard, StatusBadge). Employer/seeker/chat screens look like a different product from the public pages. |
| Neutrals | `gray` (main) mixed with `slate` (`App.vue:28`, `Jobs/JobShow.vue:131`, `components/job/JobCard.vue:19`, SCSS `resources/scss/_variables.scss:2-3`). |
| Text sizes | `text-sm` x160, `text-xs` x20, `text-lg` x18, `text-base` x14, `text-3xl` x12, `text-2xl` x7, `text-4xl` x2, `text-xl` x1, `text-5xl` x1, `text-6xl` x1, arbitrary `text-[10px]` (`ChatView.vue:161`). Body control text is 14px almost everywhere. |
| Radii | `rounded-md` x59 (controls), `rounded-lg` x29 (cards), `rounded-full` x21, bare `rounded` x7 (error boxes, candidate skill chips); counts include `sm:` variants, e.g. `sm:rounded-lg` and `sm:rounded-md` on list wrappers, which are square on mobile. |
| Shadows | `shadow-sm` x53, `shadow` x13, `shadow-md` x1 (JobCard hover), `shadow-lg` x1 (SkillPicker popover), `shadow-xl` x1 (modal). With Tailwind 4.3.5 `.shadow` and `.shadow-sm` compile to the identical value `0 1px 3px 0 rgb(0 0 0/0.1), 0 1px 2px -1px rgb(0 0 0/0.1)` (compiled output), so the 66 uses are one shadow under two names, heavier than the v3 `shadow-sm` the templates were written for (v4's light one is `shadow-xs`, `0 1px 2px 0 rgb(0 0 0/0.05)`). |
| Borders | card borders `slate-100` x6, `gray-100` x2, `gray-200` x9; dividers `divide-gray-200` x6; global default forced to `gray-200` (`tailwind.css:38-45`). |
| Spacing | Tailwind 4px steps incl. half-steps (`py-1.5`, `px-2.5`, `py-2.5`, `px-3.5`, `py-0.5`, negative `-m-1.5`/`-m-2.5`); section rhythm `py-24 sm:py-32` (Home), `py-12` (forms/pages), `py-8` (Index/Show), `py-6` (Employer); gaps `gap-x-8 gap-y-20` (`HomeView.vue:46`), `gap-6`, `gap-4`, `space-y-6`. No token layer; `@theme` defines only `primary-*` and one font (`tailwind.css:18-31`). |
| Widths | `max-w-7xl` x12, `max-w-2xl` x6, `max-w-sm` x5, `max-w-xs` x3 (incl. fixed chat bubble `ChatView.vue:158`), `max-w-xl`, `max-w-lg`, `max-w-3xl`, `max-w-5xl`, `max-w-40`; fixed `w-1/3` (`ChatView.vue:94`); `h-[calc(100vh-120px)]` (`ChatView.vue:91`). |
| Breakpoint usage | `sm:` x145, `lg:` x40, `md:` x5, `xl:` x2, `2xl:` x0: nothing is designed for 1536-2560px, containers stop at 1280px (static). |
| Z-index | `z-10` (`App.vue:75-76`, `components/SkillPicker.vue:94`), `z-50` (`Employer/EmployerDashboard.vue:150`), `-z-10` (`HomeView.vue:26`); no scale. |
| Fonts | `--font-sans: 'Inter', sans-serif` (`tailwind.css:30`) but no `@font-face`, no `<link>`, no font file or package anywhere (grep), so every user gets the fallback `sans-serif`. Declared but never delivered. |
| Motion | `animate-spin` x2, `transition*` x4; no `motion-reduce:` anywhere; no `@media` in any stylesheet. No dark mode (`dark:` x0). |
| Icons | Heroicons x3 (see section 8); inline GitHub SVG; text glyphs. |

| ID | Sev | Problem | Fix / stage |
|---|---|---|---|
| FE-050 | H | Two brand palettes (primary vs indigo) in one product | F1 tokens: one primary scale, semantic colours (success/warning/danger/info), T1 |
| FE-051 | M | `gray`/`slate` mixed; 3 border colours for the same card | F1: one neutral scale + `border`/`surface` tokens, T1 |
| FE-052 | M | No type scale tokens; arbitrary `text-[10px]`; headings differ per page | F1: Inter (local WOFF2), scale 12/14/16/18/20/24/30/36/48, T1 |
| FE-053 | M | Spacing is raw Tailwind steps with half-steps and several page paddings | F1: 4px system, container + section tokens, T1 |
| FE-054 | M | Shadow and radius scales are ad hoc (`shadow`==`shadow-sm` under v4) | F1: elevation tokens (xs/sm/md/lg/xl) and radius tokens, T1 |
| FE-055 | M | `--font-sans: Inter` declared but no font is loaded (`tailwind.css:30`) | F1: self-hosted Inter WOFF2 with `font-display: swap` + preload, T1 |
| FE-056 | L | No z-index scale; `max-w-40` (`App.vue:63`) etc. magic numbers | F1 tokens, T1 |
| FE-057 | M | No `motion-reduce`, no dark mode, no print styles | F1/S33: `prefers-reduced-motion`; dark mode optional T3 |

## 5. Tailwind, SCSS and build overlap

| ID | Sev | Where | Problem | Fix / stage |
|---|---|---|---|---|
| FE-060 | M | `Employer/EmployerDashboard.vue:165`, `168`; `Employer/ResumeAlerts.vue:81`; `Employer/CandidateSearch.vue:53`; `Seeker/Profile.vue:90`; `ChatView.vue:176`; `ContactView.vue:51`; `components/SkillPicker.vue:94` | `focus:outline-none` appears at 8 sites. Compiled by Tailwind 4.3.5 it emits only `outline-style: none` (v4's `outline-hidden` adds a `forced-colors: active` transparent outline; `outline-none` does not). The replacement focus ring is a `box-shadow` (`focus:ring-2`), which forced-colors mode drops, so these controls show no focus indicator in Windows High Contrast. | F1/S33: one focus style via `outline` with offset, no `outline-none`, T1 |
| FE-061 | M | `Auth/*`, `Jobs/JobCreate.vue`, `components/SkillPicker.vue:90` | Family-A inputs draw their only border as `ring-1` (box-shadow). Same forced-colors loss as FE-060, and the boundary colour `gray-300` is 1.47:1 against white (FE-077). | S29/F2, T1 |
| FE-062 | M | `resources/css/tailwind.css:38-56` | v3-compatibility base layer (`*{border-color:gray-200}`, `button{cursor:pointer}`, placeholder gray-400) plus `@tailwindcss/forms` styling plus per-input utilities = three competing sources for input appearance; the placeholder rule (52-55) is the cause of the 2.60:1 placeholders (FE-070). | F1: delete compat layer once components are rebuilt, T1 |
| FE-063 | L | `resources/css/tailwind.css:11-16` | `@source` includes `vendor/laravel/framework/.../Pagination/resources/views/*.blade.php` and `storage/framework/views/*.php` (leftovers of the stock Laravel stub; this app has no Laravel pagination views) and scans `**/*.scss` and `**/*.js`. Harmless but slows scanning and can leak stray class names into the bundle. | F1: trim `@source`, T1 |
| FE-064 | L | `resources/scss/_variables.scss:4-5`, `resources/scss/_base.scss:3-6`, `vite.config.js:10`, `resources/views/app.blade.php:8`, `App.vue:28` | SCSS is 2 variables in use (`$body-bg`, `$body-color`), 2 never used (`$primary`, `$primary-hover`), and one `body{}` rule: 90 bytes of CSS delivered as a separate render-blocking stylesheet. `App.vue:28` repeats the body background with `bg-slate-50`. Overlap with Tailwind: SCSS cannot see `@theme` tokens at compile time (it falls back to `var(--color-*)`). | F1: fold into `tailwind.css` `@theme` + `@layer base`; keep SCSS only if a real need remains, T1 |
| FE-065 | L | `AboutView.vue:4` | `@tailwindcss/typography` is used by exactly one element (`prose prose-blue`); `prose-blue` compiles to two link-colour variables only. It becomes useful again for legal pages and Tiptap output (S14, S38). | keep (T2) |
| FE-066 | L | `components/job/JobFilters.vue:4`, `37-43` | `lodash` is imported for a single `debounce`. | F4: VueUse `useDebounceFn` or TanStack, T1 |
| FE-067 | L | `README.md:5`, `13` | README shows a `via.placeholder.com` image and claims "headless UI components" (none installed). | docs, T1 |
| FE-068 | M | `resources/js/assets/hero_background.png` | 1024x1024 JPEG with a `.png` extension (`file` reports JFIF), 489,047 B, imported eagerly via `HomeView.vue:5` (HomeView is a static import, `router/index.js:2,12`), shown at `opacity-20`. | S10/S35: delete or replace with AVIF/WebP/CSS, T1 |
| FE-069 | L | `public/vite.svg`, `public/favicon.ico` | `vite.svg` (Vite logo) is the site favicon; `favicon.ico` is 0 bytes; `public/robots.txt` allows everything and lists no sitemap. | S36/S37, T2 |

## 6. Accessibility (WCAG 2.2 AA) and contrast

Zero occurrences in `resources/js` of `aria-describedby`, `aria-invalid`, `aria-live`, `aria-expanded`, `aria-controls`, `aria-current`, `aria-busy` (grep). 26 `<label>` for 28 form controls (the other two have `aria-label`: `ChatView.vue:173`, `Employer/EmployerDashboard.vue:160`), so labelling is mostly fine; errors are not tied to fields.

Contrast failures (normal text needs 4.5:1; UI boundaries/icons 3:1). Ratios computed from the real v4 palette:

| ID | Sev | Pair (ratio) | Where | Fix / stage |
|---|---|---|---|---|
| FE-070 | H | gray-400 on white / gray-50 (2.60 / 2.49) | placeholders everywhere (`tailwind.css:52-55` plus `placeholder:text-gray-400` on `Auth/LoginView.vue:56`, `68`; `Auth/RegisterView.vue:59`, `66`, `73`, `80`; `Jobs/JobCreate.vue:84`, `93`, `128`, `137`, `146`; `components/SkillPicker.vue:91`); post date `components/job/JobCard.vue:54` (text-xs); chat last-message preview `ChatView.vue:122` and timestamp `ChatView.vue:161` (on white bubble); footer icon `components/layout/Footer.vue:20` (needs 3:1) | F1: neutral-500 or darker for placeholder/meta text, T1 |
| FE-071 | H | white on primary-500 (3.68), the hover state of every primary button (14px semibold is not "large text") | `App.vue:57`, `68`; `HomeView.vue:32`; `NotFoundView.vue:7`; `Auth/LoginView.vue:73`; `Auth/RegisterView.vue:95`; `Jobs/JobCreate.vue:159`; `Jobs/JobShow.vue:224` | F1: hover goes darker (primary-700 = 6.70) not lighter, T1 |
| FE-072 | H | red-500 on red-50 (3.50) | login/register error boxes `Auth/LoginView.vue:43`, `47`; `Auth/RegisterView.vue:46`, `50`; list error `Jobs/JobIndex.vue:43` (bare `text-red-500` on gray-50 is 3.66) | F1/S30: danger text = red-700 on red-50 (5.88), T1 |
| FE-073 | H | green-600 on white (3.22), on green-50 (3.07) | profile saved message `Seeker/Profile.vue:84` (16px); contact success `ContactView.vue:25` | F1: success text = green-700/800, T1 |
| FE-074 | M | indigo-400 on indigo-100 (2.53) | remove "x" in skill chip `components/SkillPicker.vue:109` | F2, T1 |
| FE-075 | M | indigo-200 on indigo-600 (4.32) at 10px | own-message timestamp `ChatView.vue:161` | S27, T1 |
| FE-076 | L | primary-600 on primary-100 (4.24) | initial avatar `components/job/JobCard.vue:32` (18px bold is below the 18.66px bold large-text threshold); `Jobs/JobShow.vue:138` is 24px so it passes as large text | F1, T1 |
| FE-077 | H | input boundary gray-300 (1.47:1) and card/default border gray-200 (1.24:1) against white; WCAG 1.4.11 needs 3:1 for the visual boundary of a control | all family A/B/C/D inputs (section 3.1) | F1/S29: control border at least neutral-500 (4.84 on white), T1 |
| FE-078 | M | Focus indicators: `focus:outline-none` + ring (FE-060); no consistent `focus-visible`; custom ring colours primary-500/indigo-500 on white are about 3.7:1 (passes 3:1) but vanish in forced colours | section 3.1/3.2 | F1/S33, T1 |

Other accessibility defects:

| ID | Sev | Where | Problem | Fix / stage |
|---|---|---|---|---|
| FE-080 | H | `ChatView.vue:105-108` | Conversation rows are `<li @click>`: not focusable, no role, no keyboard activation. | S27: real list of buttons/links, T1 |
| FE-081 | M | `Auth/LoginView.vue:41-58`, `Auth/RegisterView.vue:44-54`, `Jobs/JobCreate.vue:85-154`, `Jobs/JobShow.vue:213`, `220`, `Employer/ResumeAlerts.vue:71`, `78` | Field errors are plain `<p>` with no `id`/`aria-describedby`/`aria-invalid`; the login/register summaries list only `errors[0]` per field with no links and focus is not moved to the summary on submit. | S29: `FormField` + error summary, T1 |
| FE-082 | M | `Jobs/JobIndex.vue:38-45`, `Jobs/JobShow.vue:112-115` | Loading spinners and the results change have no live region (`role="status"`/`aria-busy`); the search results count is not announced. | S30/S33, T1 |
| FE-083 | M | `components/job/JobCard.vue:23-25`, `55-57` | Two links to the same URL per card (title and "View Details"), the second with a non-descriptive name; card is not one click target. | S12: single stretched link, T1 |
| FE-084 | L | `HomeView.vue:26` | Decorative background image has a meaningful-sounding `alt`. | `alt=""`, T1 |
| FE-085 | M | `Jobs/JobIndex.vue:60-79` | Pagination: no `<nav aria-label>`, no `aria-current`, buttons have no labels beyond text, no page numbers. | S34: Pagination component, T1 |
| FE-086 | M | `views/Auth/*`, `Jobs/JobCreate.vue` | Forms have `required=""` attributes (6) but no visible required marker, no `inputmode`/`autocomplete` on most fields (`Auth/RegisterView.vue:59`, `80`), native validation bubbles unstyled. | S29, T1 |
| FE-087 | M | `Jobs/JobShow.vue:211` | File input has no drag-and-drop, no progress, no cancel, no client-side type/size check (limit is 2 MB on the server, `ApplicationController.php:69`). | S19/S20, T2 |
| FE-088 | L | `components/StatusBadge.vue:23` | Status is conveyed by colour plus the raw lower-case enum word (`pending`), not a localized label or icon. | F2/S31, T1 |

## 7. Mobile, overflow and truncation (all static analysis, not rendered)

| ID | Sev | Where | Problem | Fix / stage |
|---|---|---|---|---|
| FE-090 | H | `ChatView.vue:91-94` | Two panes always side by side, list `w-1/3` (about 106px at 320px) and chat 2/3: unusable on phones. | S27: 3-pane desktop, stacked navigation on mobile, T1 |
| FE-091 | M | `ChatView.vue:91` | Height `calc(100vh-120px)` assumes a fixed 120px of chrome (header 80px-ish plus padding); on mobile browsers `100vh` ignores the dynamic toolbar. | `dvh` + layout-owned height, T1 |
| FE-092 | M | the six pages in section 3.6 | No base horizontal padding below 640px (`py-6 sm:px-6`), so headings and non-card text touch the viewport edge. | S32: layout container tokens, T1 |
| FE-093 | M | `Employer/EmployerDashboard.vue:122-124`, `Employer/CandidateSearch.vue:77-79`, `Employer/CandidateMatch.vue:59-61` | Email address in a `flex` paragraph with no `break-all`/`truncate`/`min-w-0`: a long address can overflow its row at 320px. | S32, T1 |
| FE-094 | M | `Employer/EmployerDashboard.vue:113`, `Employer/CandidateSearch.vue:68`, `Employer/CandidateMatch.vue:50`, `ChatView.vue:116-122` | `truncate` hides important identifying data (applicant and candidate name, partner name, job title, last message) with no `title`/tooltip or expand. | S32/S34: allow wrap or tooltip, T1 |
| FE-095 | L | `components/job/JobCard.vue:12-15`, `49` | Double truncation: JS cuts the description at 150 characters and adds "..." and CSS also clamps to 2 lines. The excerpt is derived from the full description by regex on every card. | S12: server-provided `summary`, T1 |
| FE-096 | L | `components/job/JobCard.vue:20-35` | Title/company block has no `min-w-0`; a single very long word can push the logo (`ml-4 shrink-0`) out. | S12, T1 |
| FE-097 | M | `Jobs/JobShow.vue:128-231` | On mobile the apply card sits after the full description; no sticky apply bar. | S13, T1 |
| FE-098 | M | `HomeView.vue:25-28`, `46` | Hero is roughly 224px padding top and bottom plus content at `lg` and 80px row gaps in the job grid; the grid class set `mx-auto max-w-2xl lg:mx-0 lg:max-w-none` is a template leftover. | S10, T1 |
| FE-099 | M | whole app | No design for 1536-2560px: containers stop at `max-w-7xl`, `2xl:` unused, hero image `object-cover` stretched; tables do not exist yet (lists), but S34 needs a mobile card mode. | S32, T1 |
| FE-100 | L | `components/layout/Footer.vue:3-4` | `overflow-hidden` + `-mb-6` + `columns-2` for spacing; fragile. | S9, T1 |

## 8. Icons: Heroicons usage and stand-ins to replace with Lucide

| Item | Where |
|---|---|
| Heroicons import (only 3 icons, `@heroicons/vue/24/outline`) | `App.vue:4`: `Bars3Icon` (`App.vue:41`), `XMarkIcon` (`App.vue:83`), `UserCircleIcon` (`App.vue:62`) |
| Inline SVG (GitHub mark) | `components/layout/Footer.vue:22-24` |
| Text glyphs acting as icons | `×` remove: `components/SkillPicker.vue:109`; `→` / `&rarr;`: `HomeView.vue:33`, `50`; `Jobs/JobShow.vue:178`, `179`; `NotFoundView.vue:8`; `components/job/JobCard.vue:56`; `←` `Jobs/JobShow.vue:110`; `&middot;` separators `Seeker/Profile.vue:68`, `113` |
| CSS-drawn spinner (not an icon component) | `Jobs/JobIndex.vue:39`, `Jobs/JobShow.vue:113` |

FE-101 (L): replace with a single `Icon` wrapper over `lucide-vue-next`, decorative by default (`aria-hidden`), `aria-label` when meaningful (F3, T1).

## 9. State, data and API handling

| ID | Sev | Where | Problem | Fix / stage |
|---|---|---|---|---|
| FE-110 | H | `components/SkillPicker.vue:49`, `components/job/JobFilters.vue:22-23`, `ChatView.vue:41`, `54`, `75`, `Employer/CandidateSearch.vue:20`, `Employer/ResumeAlerts.vue:17`, `31`, `47`, `Employer/CandidateMatch.vue:18`, `Jobs/JobShow.vue:48`, `84`, `Employer/EmployerDashboard.vue:46`, `65`, `Seeker/Profile.vue:22`, `43`, `Jobs/JobCreate.vue:32-33` | 10 components/views call the API client directly (19 call sites); only 2 Pinia stores exist (auth, job) holding 9 call sites (auth 6 incl. the CSRF cookie, job 3). No query layer, no cache, no cancellation, no retry, no request dedup. | F4: TanStack Query + typed API modules, T1 |
| FE-111 | M | `components/job/JobFilters.vue:19-31`, `Jobs/JobCreate.vue:29-40` | Categories and job types are fetched on every mount in two places and unwrapped with `catRes.data.data \|\| catRes.data` (26-27, 35-36) because endpoints return bare arrays while `/jobs` returns a resource envelope. Response shapes differ per endpoint: `/jobs` resource `{data,meta}`, `/candidates` raw paginator, `/employer/applications` and `/seeker/applications` raw model arrays, `/user` raw model. | backend API Resources; F4, T1 |
| FE-112 | M | `stores/auth.js:12-15`, `stores/job.js:5-11` | UI error/loading state lives inside Pinia stores (`errors`, `generalError`, `loading`, `error`, `errorStatus`) and is shared across unrelated operations (`jobStore.loading` serves list, detail and create). | F4: server state in TanStack Query, Pinia only for session/UI, T1 |
| FE-113 | M | `views/Jobs/JobShow.vue:35-43`, `views/Employer/EmployerDashboard.vue:12-18`, `ChatView.vue:9-18` | Large blocks of per-component state with manual reset functions; ChatView mutates API objects (`ChatView.vue:79`). | composables, T1 |
| FE-114 | L | `stores/job.js:37`, `stores/auth.js:77`, `90`, `components/job/JobFilters.vue:29`, `ContactView.vue:14`, `Jobs/JobShow.vue:52` | 6 `console.*` calls are the only error reporting for several failures. | F4/S30: central error reporter + toast, T1 |
| FE-115 | L | `app/Http/Controllers/Api/AuthController.php:50`, `73` | Login/register also return a Sanctum bearer `token` that the SPA ignores (cookie auth only); an unused credential is minted per login. | backend cleanup, T1 |

### 9.1 Feedback per API call (loading / error / success)

| Call | Where | Loading | Error | Success |
|---|---|---|---|---|
| GET `/sanctum/csrf-cookie`, POST `/login`, `/register` | `stores/auth.js:52-53`, `64-65` | button disabled only (label unchanged) | summary box (422) or general text | silent redirect |
| POST `/logout` | `stores/auth.js:75` | none | `console.error` only | silent redirect to `/` |
| GET `/user` | `stores/auth.js:86` (guard) | none (blank page / guest header, FE-007) | swallowed (401 = guest), others `console.error` | none |
| GET `/jobs` | `stores/job.js:29` | spinner (JobIndex), none (Home) | red text, no retry (JobIndex), none (Home) | n/a |
| GET `/jobs/{slug}` | `stores/job.js:50` | spinner | 404 panel / error + retry | n/a |
| POST `/jobs` | `stores/job.js:66` | button disabled, label unchanged | field errors + top error | silent redirect |
| GET `/categories`, `/job-types` | `JobFilters.vue:22-23` / `JobCreate.vue:32-33` | none | `console.error` / top error | n/a |
| GET `/skills` | `SkillPicker.vue:49` | none | inline text | n/a |
| POST `/profile/skills` | `Seeker/Profile.vue:43` | button disabled | red text | green text (low contrast), never dismissed |
| GET `/seeker/applications` | `Profile.vue:22` / `JobShow.vue:48` | text | red text / `console.error` only | n/a |
| POST `/jobs/{id}/apply` | `Jobs/JobShow.vue:84` | label "Submitting...", no upload progress or cancel | field + top errors, 409 and 422 handled | green panel |
| GET `/employer/applications` | `EmployerDashboard.vue:65` | text | red text | n/a |
| POST `/conversations` | `EmployerDashboard.vue:46` | button disabled | inline in modal | redirect to chat |
| GET `/candidates` | `CandidateSearch.vue:20` | text | red text | n/a (page 1 only, FE-032) |
| GET `/jobs/{id}/matches` | `CandidateMatch.vue:18` | text | red text | n/a |
| GET/POST/DELETE `/alerts` | `ResumeAlerts.vue:17`, `31`, `47` | text / button disabled / none | red text | silent list refresh |
| GET `/conversations`, `/conversations/{id}` | `ChatView.vue:54`, `41` | text | red text | n/a |
| POST `/conversations/{id}/messages` | `ChatView.vue:75` | none, send button never disabled | red text, text restored | message appended |
| Contact form | `ContactView.vue:12-16` | none | none | fake success |

## 10. Cross-cutting: security, privacy and data defects that surface in the UI

| ID | Sev | Where | Problem | Fix / stage |
|---|---|---|---|---|
| FE-120 | B | see FE-034 | Public resume files. | S19, T1 |
| FE-121 | H | `app/Http/Controllers/Api/CandidateController.php:25`, `43` | Any employer can list every seeker account (11 in the dev DB) with name and email, no consent or visibility setting. | S16-18/S24: candidate visibility + `CandidateResource`, T2 |
| FE-122 | M | `app/Http/Controllers/Api/ApplicationController.php:19-36`, `41-50` | Employer and seeker application endpoints return raw Eloquent models (every column, including `resume_path`). | API Resources, T1 |
| FE-123 | M | `database/migrations/2026_01_28_095237_create_job_board_tables.php:52-60` | `applications` has no unique `(job_id, user_id)`; duplicate protection is a PHP `exists()` check (`ApplicationController.php:64`) that races under double submit. | backend, T1 |
| FE-124 | M | `app/Http/Controllers/Api/AuthController.php:23` | Password policy min 8; no `throttle` middleware on `/login` or `/register` (`routes/api.php:16-17`, `bootstrap/app.php:16-26`), no lockout, no verification. | S15, T1 |

## 11. Things to preserve (do not regress in the rebuild)

- Cookie-based Sanctum auth with a single axios client and `errorMessage()` (`services/api.js:22-27`); the `FormData` note at `services/api.js:6-7`.
- `safeRedirect()` open-redirect protection and its tests.
- Job descriptions are rendered as escaped text (`Jobs/JobShow.vue:158-159`); when Tiptap arrives output must be sanitized server-side and rendered through a sanitizer, never raw `v-html`.
- `companyWebsite` scheme check (`Jobs/JobShow.vue:18-23`); `rel="noopener noreferrer"` on external links.
- `role="alert"` on most error messages and a labelled control for 26 of 28 fields; the focus move into the modal (`EmployerDashboard.vue:27-28`).
- SkillPicker's latest-wins guard (`components/SkillPicker.vue:37`, `50`) and the literal-LIKE skill search (`app/Support/BooleanSearch.php:94-98`).
