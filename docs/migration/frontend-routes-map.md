# Frontend routes map (P0-D)

Part 1 maps what exists today (SPA route -> view -> API calls). Part 2 lists backend endpoints that have no screen. Part 3 proposes the route tree for the new layouts with the role each route requires. Problem ids (`FE-nnn`) point into `frontend-inventory.md`; section ids (S9..S42) and tiers into `feature-gap-matrix.md`.

Everything in Parts 1 and 2 was read from `resources/js/router/index.js`, the views and `routes/api.php`; nothing was run.

## Part 1. Current SPA routes

Router: `createWebHistory()`, one global guard `authGuard` (`router/index.js:96-112`), `scrollBehavior` that restores scroll or goes to top (`114-116`). Laravel serves the SPA for every path except `api`, `sanctum`, `storage` and `/up` (`routes/web.php:8`, always HTTP 200: FE-009). `meta.requiresAuth` = any logged-in user, `meta.role` = that role only, `meta.guestOnly` = redirect away when logged in. The guard first awaits `GET /api/user` once per page load (`router/index.js:100`).

| # | Path (name) | Component (`router/index.js` line) | Guard meta | API calls made (file:line) | Notes |
|---|---|---|---|---|---|
| 1 | `/` (`home`) | `HomeView.vue` (static import, 12) | none | `GET /api/jobs?page=1` through `jobStore.fetchJobs` (`HomeView.vue:11`, `stores/job.js:29`) | fake companies strip (FE-022) |
| 2 | `/login` (`login`) | `Auth/LoginView.vue` (17) | `guestOnly` | `GET /sanctum/csrf-cookie`, `POST /api/login` (`stores/auth.js:64-65`) | `?redirect=` honoured through `safeRedirect`; default target `/jobs` |
| 3 | `/register` (`register`) | `Auth/RegisterView.vue` (23) | `guestOnly` | `GET /sanctum/csrf-cookie`, `POST /api/register` (`stores/auth.js:52-53`) | role select, default employer (FE-026) |
| 4 | `/jobs` (`jobs`) | `Jobs/JobIndex.vue` (29) | none | `GET /api/jobs` (params `page`, `search`, `category_id`, `type`) (`stores/job.js:29`); `JobFilters`: `GET /api/categories`, `GET /api/job-types` (`JobFilters.vue:22-23`) | state not in URL (FE-037) |
| 5 | `/jobs/create` (`job-create`) | `Jobs/JobCreate.vue` (34) | `requiresAuth`, `role: employer` | `GET /api/categories`, `GET /api/job-types` (`JobCreate.vue:32-33`); `GET /api/skills?query=` (SkillPicker `SkillPicker.vue:49`); `POST /api/jobs` (`stores/job.js:66`) | must stay before `/jobs/:slug` |
| 6 | `/jobs/:slug` (`job-details`) | `Jobs/JobShow.vue` (40) | none | `GET /api/jobs/{slug}` (`stores/job.js:50`); seekers: `GET /api/seeker/applications` (`JobShow.vue:48`); `POST /api/jobs/{id}/apply` multipart (`JobShow.vue:84`) | slug route is a SEO target (S37) |
| 7 | `/about` (`about`) | `AboutView.vue` (45) | none | none | placeholder text (FE-020) |
| 8 | `/contact` (`contact`) | `ContactView.vue` (80) | none | none (the submit is `console.log`, FE-021) | fake success |
| 9 | `/employer/dashboard` (`employer-dashboard`) | `Employer/EmployerDashboard.vue` (50) | `requiresAuth`, `role: employer` | `GET /api/employer/applications` (`EmployerDashboard.vue:65`); `POST /api/conversations` (`:46`); resume link `/storage/{resume_path}` (`:130`, public file, FE-034) | links to rows 5 (`EmployerDashboard.vue:93`), 6 (`:105`), 10 (`:82`), 11 (`:83`), 12 (`:106`) and 14 (router push at `:54`) |
| 10 | `/employer/search` (`candidate-search`) | `Employer/CandidateSearch.vue` (56) | `requiresAuth`, `role: employer` | `GET /api/candidates` (params `search`, `skills[]`) (`CandidateSearch.vue:20`); `GET /api/skills` | page 1 only (FE-032) |
| 11 | `/employer/alerts` (`resume-alerts`) | `Employer/ResumeAlerts.vue` (62) | `requiresAuth`, `role: employer` | `GET /api/alerts`, `POST /api/alerts`, `DELETE /api/alerts/{id}` (`ResumeAlerts.vue:17`, `31`, `47`) | alerts never evaluated (FE-030) |
| 12 | `/jobs/:id/match` (`candidate-match`) | `Employer/CandidateMatch.vue` (68) | `requiresAuth`, `role: employer` | `GET /api/jobs/{id}/matches` (`CandidateMatch.vue:18`) | employer-owned jobs only (403 otherwise) |
| 13 | `/profile` (`profile`) | `Seeker/Profile.vue` (74) | `requiresAuth` (both roles) | `GET /api/user` (`Profile.vue:33`); seekers: `GET /api/seeker/applications` (`:22`), `POST /api/profile/skills` (`:43`), `GET /api/skills` | one page for two roles (FE-027) |
| 14 | `/chat` (`chat`) | `ChatView.vue` (85) | `requiresAuth` (both roles) | `GET /api/conversations` (`ChatView.vue:54`), `GET /api/conversations/{id}` (`:41`), `POST /api/conversations/{id}/messages` (`:75`); `?id=` selects a conversation | no polling (FE-040) |
| 15 | `/:pathMatch(.*)*` (`not-found`) | `NotFoundView.vue` (91) | none | none | client-side 404 on an HTTP 200 (FE-009) |

Global calls outside routes: `GET /api/user` in the guard (`stores/auth.js:86`), `POST /api/logout` (`stores/auth.js:75`, from `App.vue:14-17`).

Route-guard behaviour worth keeping or fixing:
- Unauthenticated access to a protected route -> `{ name: 'login', query: { redirect } }` (`router/index.js:102-104`). Keep.
- Wrong role -> silent redirect to `jobs` (`105-107`). Replace with the role's home or a 403 page (FE-008).
- `guestOnly` and logged in -> `safeRedirect(query.redirect)` defaulting to `/jobs` (`108-110`). Default should be the role home.

## Part 2. Backend endpoints with no screen today

From `routes/api.php`. "Screen" means an SPA route or component calls it.

| Endpoint | Middleware / role | Controller | Screen | Notes |
|---|---|---|---|---|
| `GET /api/companies` | public | `CompanyController@index` (`:14`) | none | paginated 15 with active job counts; feeds the proposed `/companies` directory (S22, S10) |
| `GET /api/companies/{slug}` | public | `CompanyController@show` (`:24`) | none | company with active jobs; feeds `CompanyShow` |
| `POST /api/companies` | employer | `CompanyController@store` (`:33`) | none | register already creates a default company (`AuthController.php:35-41`), so this returns 409 for any registered employer |
| `PUT /api/companies/{id}` | employer | `CompanyController@update` (`:50`) | none | feeds `CompanyForm`; re-slugs on rename (`:59-61`) |
| `PUT /api/jobs/{id}` | employer | `JobController@update` (`:86`) | none | feeds job edit/close (S14); accepts `status` active/closed |
| `DELETE /api/jobs/{id}` | employer | `JobController@destroy` (`:106`) | none | feeds job delete/archive |
| `POST /api/skills` | any auth | `SkillController@store` (`:30`) | none | creating skills from the picker; also an unrestricted write for any user (moderation question for S39) |
| `token` in `POST /api/login` and `/api/register` responses | | `AuthController.php:50`, `73` | ignored | SPA uses cookie auth only (FE-115) |

Endpoints that are used: `register`, `login`, `logout`, `user`, `jobs` (index, show, store), `categories`, `job-types`, `skills` (index), `profile/skills`, `employer/applications`, `seeker/applications`, `jobs/{id}/apply`, `candidates`, `jobs/{id}/matches`, `alerts` (index, store, destroy), `conversations` (index, store, show, messages).

Missing endpoints that the existing screens imply: application status change (none exists, FE-029), password reset, email verification, contact form, job report.

## Part 3. Proposed route tree

Conventions:
- One layout per audience: `PublicLayout`, `AuthLayout`, `CandidateLayout`, `EmployerLayout`, `AdminLayout`, `ErrorLayout`. A route declares `meta.layout`, `meta.role` (one of `guest`, `any`, `seeker`, `employer`, `admin`), `meta.verified` (needs a verified email, T2), `meta.title` (i18n key, also used for `document.title`) and `meta.breadcrumb`.
- Role names are the current ones (`seeker`, `employer`, `users.role`); `admin` is the new capability (an `is_admin` flag or a widened role, see the gap matrix C11). The user-facing words "candidate" and "employer" are used in paths.
- `SSR` = also served by a Blade route registered BEFORE the SPA catch-all (S37); the SPA route stays for client navigation.
- Tier = the tier of the page itself (gap matrix). `API` shows existing (`ok`) versus new (`new`) endpoints.
- The `SSR` column applies from S37 (T2) onward: Blade pages are not part of T1 scope even where the SPA page itself is T1.

### 3.1 PublicLayout (role: any, guests included)

| Path | Page | Role | SSR | Tier | API |
|---|---|---|---|---|---|
| `/` | Home (S10) | any | yes | T1 | `GET /home` new; `GET /jobs` ok; `GET /locations` new (T2) |
| `/jobs` | JobSearch (S11), filters in the query string | any | yes | T1 / T2 full filters | `GET /jobs` ok (extended); `GET /jobs/facets` new (T2); `POST /saved-searches` new (needs seeker) |
| `/jobs/:slug` | JobDetail (S13) | any (apply needs `seeker`) | yes | T1 | `GET /jobs/{slug}` ok (extended); `GET /jobs/{slug}/similar` new; `POST /reports` new |
| `/companies` | Companies directory | any | yes | T1 | `GET /companies` ok |
| `/companies/:slug` | CompanyShow (S22) | any | yes | T1 | `GET /companies/{slug}` ok (extended) |
| `/jobs/category/:slug`, `/jobs/in/:city` | landing pages (SEO) | any | yes (Blade first) | T2 | same as `/jobs` |
| `/about` | About | any | yes | T1 | none |
| `/contact` | ContactForm | any | yes | T2 | `POST /contact` new |
| `/help` | Help Center | any | yes | T2 | content only (or `GET /help-articles` new) |
| `/help/faq` | FAQ | any | yes | T2 | content only |
| `/privacy`, `/terms`, `/cookies`, `/accessibility` | legal and accessibility statement | any | yes | T1 | none |
| `/report` | content report form (also a dialog from job/company/chat) | any | no | T2 | `POST /reports` new |
| `/offline` | offline fallback (service worker target) | any | static | T3 | none |

### 3.2 AuthLayout (role: guest only unless noted)

| Path | Page | Role | Tier | API |
|---|---|---|---|---|
| `/login` | Login | guest | T1 | `POST /login` ok (throttled, no token) |
| `/register` | Registration chooser (candidate or employer) | guest | T1 | none |
| `/register/candidate` | RegisterCandidate | guest | T1 | `POST /register/candidate` new (or `POST /register` with `role`) |
| `/register/employer` | RegisterEmployer (creates company) | guest | T1 | `POST /register/employer` new |
| `/forgot-password` | ForgotPassword | guest | T1 | `POST /forgot-password` new |
| `/reset-password/:token` | ResetPassword | guest | T1 | `POST /reset-password` new |
| `/verify-email` | verification notice and resend | any logged-in, unverified | T2 | `POST /email/verification-notification` new |
| `/verify-email/:id/:hash` | verification link handler (signed) | any logged-in | T2 | `GET /email/verify/{id}/{hash}` new (signed) |

### 3.3 CandidateLayout (role: `seeker`)

| Path | Page | Role | Tier | API |
|---|---|---|---|---|
| `/candidate` | CandidateDashboard (S21) | `seeker` | T2 widgets (T1: redirect to applications) | `GET /candidate/dashboard` new |
| `/candidate/profile` (+ `/:section`) | Profile sections (S16-18): personal, experience, education, certifications, skills, languages, preferences, salary, availability, visibility | `seeker` | T2 | `GET/PUT /candidate/profile` new; `POST /profile/skills` ok (replaced by levelled skills) |
| `/candidate/documents` | ResumeManager (S19) | `seeker` | T1 (download) / T2 (manager) | `GET/POST/PATCH/DELETE /resumes` new; `GET /resumes/{id}/download` new (authorized) |
| `/candidate/documents/builder` | ResumeBuilder | `seeker` | T3 | `GET/PUT /resume-documents` new |
| `/candidate/applications` | ApplicationsHistory (DataTable) | `seeker` | T1 | `GET /seeker/applications` ok (paginate, filter, Resource) |
| `/candidate/applications/:id` | application detail (status timeline, withdraw) | `seeker` | T2 | `GET /applications/{id}` new; `POST /applications/{id}/withdraw` new |
| `/candidate/favorites` | Favourites | `seeker` | T2 | `GET /favorites` new; `PUT/DELETE /jobs/{id}/favorite` new |
| `/candidate/saved-searches` | SavedSearches | `seeker` | T2 | `GET/POST/PATCH/DELETE /saved-searches` new |
| `/candidate/messages` and `/:conversationId` | Chat (S27) | `seeker` | T1 | `GET /conversations` ok (+ search, unread); `GET /conversations/{id}` ok (cursor); `POST /conversations/{id}/messages` ok; mark-read new |
| `/candidate/notifications` | Notifications list (S28) | `seeker` | T2 | `GET /notifications` new; `POST /notifications/{id}/read`, `POST /notifications/read-all` new |
| `/candidate/settings` (+ `/notifications`, `/privacy`, `/security`) | Settings | `seeker` | T1 account / T2 rest | `PATCH /account` new; `PUT /account/password` new; `GET/PUT /notification-preferences` new |

Apply flow (not a route): `ApplicationDialog` opened from `/jobs/:slug` or the job card; `POST /jobs/{id}/apply` ok (extended).

### 3.4 EmployerLayout (role: `employer`)

| Path | Page | Role | Tier | API |
|---|---|---|---|---|
| `/employer` | EmployerDashboard (S23): KPIs, new applications, interviews, charts | `employer` | T1 / T3 charts | `GET /employer/dashboard` new |
| `/employer/jobs` | JobsManagement table with bulk actions | `employer` | T1 | `GET /employer/jobs` new (server-side table); bulk endpoint new |
| `/employer/jobs/new` | JobForm create (S14) | `employer` | T1 / T2 | `POST /jobs` ok (extended); `GET /categories`, `/job-types`, `/skills` ok; reference-data endpoints new |
| `/employer/jobs/:id/edit` | JobForm edit | `employer` | T1 | `GET /employer/jobs/{id}` new; `PUT /jobs/{id}` ok |
| `/employer/jobs/:id/duplicate` | JobForm prefilled copy | `employer` | T2 | `POST /jobs/{id}/duplicate` new |
| `/employer/jobs/:id/applications` | ATS: table and Kanban (S25) | `employer` | T2 / T3 Kanban | `GET /employer/jobs/{id}/applications` new; `PATCH /applications/{id}/status` new |
| `/employer/applications` and `/:id` | all applications; application detail (notes, history, resume) | `employer` | T2 | `GET /employer/applications` ok (paginate, Resource); `GET /applications/{id}` new; notes endpoints new |
| `/employer/jobs/:id/matches` | candidate matches (was `/jobs/:id/match`) | `employer` | T1 | `GET /jobs/{id}/matches` ok |
| `/employer/candidates` | CandidateSearch (S24) | `employer` | T1 / T2 | `GET /candidates` ok (privacy-aware Resource, paginated) |
| `/employer/candidates/:id` | candidate profile view | `employer` | T2 | `GET /candidates/{id}` new |
| `/employer/candidates/lists` | saved candidates and lists | `employer` | T2 | `GET/POST /candidate-lists` new |
| `/employer/alerts` | resume alerts | `employer` | T2 | `GET/POST/DELETE /alerts` ok (needs an evaluator, FE-030) |
| `/employer/interviews` (+ `/calendar`) | interviews (S26) | `employer` | T3 | `GET/POST/PATCH /interviews` new |
| `/employer/messages` and `/:conversationId` | Chat | `employer` | T1 | as candidate chat; `POST /conversations` ok (employer starts) |
| `/employer/notifications` | Notifications | `employer` | T2 | as candidate |
| `/employer/company` | CompanyForm (S22) | `employer` | T1 / T2 | `PUT /companies/{id}` ok; uploads new |
| `/employer/settings` (+ sub-pages) | Settings | `employer` | T1 / T2 | as candidate |

### 3.5 AdminLayout (role: `admin`)

All T3 (S39). Every list is a DataTable with server-side paging.

| Path | Page | Role | API (all new, `/api/admin/*`) |
|---|---|---|---|
| `/admin` | dashboard (counts, queues) | `admin` | `GET /admin/stats` |
| `/admin/users`, `/:id` | users | `admin` | `GET/PATCH /admin/users`, suspend, impersonate (optional) |
| `/admin/candidates` | candidate profiles | `admin` | `GET /admin/candidates` |
| `/admin/companies`, `/:id` | companies, verification | `admin` | `GET/PATCH /admin/companies`, `POST /admin/companies/{id}/verify` |
| `/admin/jobs` | jobs and moderation | `admin` | `GET/PATCH /admin/jobs` |
| `/admin/applications` | applications | `admin` | `GET /admin/applications` |
| `/admin/reference/countries`, `/regions`, `/cities`, `/languages` | reference data CRUD | `admin` | `/admin/countries`, `/regions`, `/cities`, `/languages` |
| `/admin/skills`, `/admin/categories` | skills and categories CRUD | `admin` | `/admin/skills`, `/admin/categories` |
| `/admin/translations` | translations editor | `admin` | `/admin/translations` |
| `/admin/reports`, `/admin/moderation` | content reports and moderation queue | `admin` | `/admin/reports` |
| `/admin/verification` | company verification queue | `admin` | `/admin/verifications` |
| `/admin/settings` | site settings | `admin` | `/admin/settings` |
| `/admin/audit-log` | audit log | `admin` | `GET /admin/audit-logs` |

### 3.6 ErrorLayout (no role; rendered by Blade for HTTP errors and by the SPA for client-side states)

| Path / trigger | Page | Notes |
|---|---|---|
| `/401` or any API 401 | Unauthorized: sign in again, keeps `?redirect` | interceptor sends to `/login?redirect=` (F4) |
| `/403` or any API 403 | Forbidden | replaces the silent bounce (FE-008) |
| catch-all `/:pathMatch(.*)*` | NotFound (real HTTP 404 from a Blade view for crawlers) | register Blade 404 handling so unknown paths do not return 200 (FE-009) |
| `/419` | Session expired: reload and retry | CSRF mismatch |
| `/429` | Too many requests (shows `Retry-After`) | |
| `/500` | Server error with request id | |
| `/503` | Maintenance | static, no JS dependency |
| `/offline` | Offline | T3 with S36 |

### 3.7 Legacy paths to redirect (keep inbound links and the 166 current tests meaningful during migration)

| Current | Redirect to | Condition |
|---|---|---|
| `/jobs/create` | `/employer/jobs/new` | employer |
| `/employer/dashboard` | `/employer` | employer |
| `/employer/search` | `/employer/candidates` | employer |
| `/jobs/:id/match` | `/employer/jobs/:id/matches` | employer (note `:id` is a numeric id here, `:slug` on `/jobs/:slug`) |
| `/profile` | `/candidate/profile` (seeker) or `/employer/company` (employer) | by role |
| `/chat?id=N` | `/candidate/messages/N` or `/employer/messages/N` | by role |
| `/login?redirect=...` | unchanged (query contract kept) | |

### 3.8 Routing rules to carry over

- Static segments before parameters: with `/jobs/create` moved under `/employer/jobs/new` the `/jobs/:slug` collision disappears, but slugs such as `create`, `facets`, `new` should be reserved at job creation.
- Files that exist under `public/` (fonts, `build/`, `manifest.webmanifest`, `sw.js`) are served by the web server before Laravel because the stock `.htaccess` forwards only non-files to `index.php`; the nginx equivalent is `try_files`.
- Blade SEO routes (`/`, `/jobs`, `/jobs/{slug}`, `/companies*`, legal pages, `sitemap.xml`, `robots.txt`) must be registered before `Route::view('/{any?}', 'app')` (`routes/web.php:8`); the catch-all regex excludes only `api`, `sanctum`, `storage` and `up`, so any new non-SPA prefix (`sitemap.xml`, `robots.txt`, `.well-known`, `fonts`, `build`, `manifest.webmanifest`, `sw.js`) must be added or served earlier by the web server.
- Guard order: resolve session (`GET /api/user`), then `guestOnly`, then role, then `verified`; unknown role access -> 403 page, not a bounce.
- Every route sets a title, a breadcrumb and a layout; the router announces the new title for screen readers (FE-006).
- Query-string contracts that must stay stable because they are shareable: `/jobs?q=&category=&type=&location=&mode=&sort=&page=` (S11) and `/login?redirect=`.
