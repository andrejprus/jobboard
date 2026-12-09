# Strings inventory

Audit date: 2026-12-09. Read-only audit by agent P0-C. Every row below was produced by a parser, not by sampling, and every `file:line` was verified automatically against the file on disk.

Method:
- Vue templates: `@vue/compiler-sfc` AST (text nodes, static attributes, directive and interpolation expressions); `<script>` and `.js`: `@babel/parser` (string and template literals). The repository's own `node_modules` were used, nothing was installed.
- PHP: `token_get_all` over `app/`, `routes/`, `bootstrap/app.php`, `database/{seeders,factories,migrations}` and `resources/views`.
- Candidates that look like human text were mapped one by one to a proposed key; a script then checked that (a) every candidate is mapped, (b) the cited line really contains the text, (c) every manually added row (server-supplied text render sites, formats, Blade, framework strings) matches its line. Counts below are computed from the table, not typed.
- Proposed keys are semantic (`module.section.name`), never English sentences, and never built from template literals. Where the UI today derives a label from data (application status, role, lookup names) the key list is explicit.
- Keys in `{curly}` after a dot are explicit expansions (`enums.application_status.{pending,reviewed,rejected,hired}`) or a data slug (`lookups.job_types.{slug}`). `errors.codes.*` and `validation.*` mean "text chosen by the server, to be replaced by a code-to-key map in the SPA".

## 1. Totals

| Measure | Count |
|---|---|
| Rows in the table (one per occurrence, sentence fragments folded into their parent) | 427 |
| Translatable occurrences with a concrete key | 336 |
| Distinct proposed keys (after expanding `{a,b}` lists) | 299 |
| Server-supplied text render sites (key chosen by the server: `errors.codes.*`, `validation.*`) | 33 |
| Log messages (not user-facing, stay English) | 7 |
| Non-translatable literals (glyphs, proper nouns, demo/seed data, developer text) | 43 |
| Extractor false positives (Tailwind class lists, headers, SQL) | 8 |

By area:

| Area | Rows | Translatable |
|---|---|---|
| Backend PHP (app/, routes/) | 61 | 57 |
| Blade | 13 | 12 |
| Database seed/lookup data | 36 | 13 |
| Framework-originated (vendor) | 10 | 7 |
| Frontend (resources/js) | 307 | 247 |

## 2. Per-module totals (module = first key segment = future `lang/<locale>/<module>.php` file and `locales/<locale>/<module>.json` chunk)

| Module | Occurrences | Distinct keys | Notes |
|---|---|---|---|
| jobs | 49 | 46 | job list, card, filters, form, detail |
| validation | 32 | 27 | custom messages and attribute names |
| nav | 30 | 19 | header, mobile menu, footer |
| applications | 27 | 26 | apply form, applications lists (employer/seeker), server messages |
| chat | 21 | 19 | conversations, composer, start-chat dialog |
| common | 21 | 16 | shared actions, states, pagination, generic/network errors, app name |
| candidates | 20 | 17 | candidate search and match |
| lookups | 20 | 15 | category and job-type names stored in the database |
| auth | 16 | 14 | login/register forms and server auth messages |
| profile | 16 | 16 | seeker/employer profile page |
| alerts | 16 | 14 | resume alerts |
| errors | 12 | 12 | 404 page, role messages, framework HTTP errors |
| mail | 12 | 12 | job-applied mail |
| home | 9 | 9 | landing page |
| companies | 7 | 6 | company defaults and errors |
| contact | 7 | 7 | contact form (has no backend) |
| employer | 6 | 6 | employer dashboard |
| skills | 5 | 5 | skill picker |
| enums | 4 | 7 | role, application status, job status labels |
| search | 3 | 3 | boolean search operator words |
| about | 3 | 3 | about page (placeholder copy) |
| **total** | **336** | **299** | |

By kind of translatable occurrence: link 45, label 45, error 41, validation-attribute 30, heading 26, button 21, text 17, lookup-data 13, empty 13, mail 12, placeholder 11, loading 9, success 8, server-text 7, framework 7, aria 5, enum-label 4, stored-default 3, format 3, syntax-token 3, sr-only 3, plural 3, validation 2, brand 2, confirm 1, alt 1, title 1.

## 3. Per-file counts

| File | Rows | Translatable | Server-text sites | Logs | Non-translatable | False positives |
|---|---|---|---|---|---|---|
| app/Http/Controllers/Api/ApplicationController.php | 7 | 6 | 0 | 1 | 0 | 0 |
| app/Http/Controllers/Api/AuthController.php | 9 | 8 | 0 | 0 | 1 | 0 |
| app/Http/Controllers/Api/CandidateController.php | 2 | 2 | 0 | 0 | 0 | 0 |
| app/Http/Controllers/Api/ChatController.php | 8 | 8 | 0 | 0 | 0 | 0 |
| app/Http/Controllers/Api/CompanyController.php | 6 | 6 | 0 | 0 | 0 | 0 |
| app/Http/Controllers/Api/JobController.php | 4 | 4 | 0 | 0 | 0 | 0 |
| app/Http/Controllers/Api/ProfileController.php | 2 | 2 | 0 | 0 | 0 | 0 |
| app/Http/Controllers/Api/ResumeAlertController.php | 4 | 4 | 0 | 0 | 0 | 0 |
| app/Http/Controllers/Api/SkillController.php | 2 | 2 | 0 | 0 | 0 | 0 |
| app/Http/Middleware/EnsureUserHasRole.php | 1 | 1 | 0 | 0 | 0 | 0 |
| app/Http/Requests/StoreJobRequest.php | 8 | 8 | 0 | 0 | 0 | 0 |
| app/Http/Requests/UpdateJobRequest.php | 1 | 1 | 0 | 0 | 0 | 0 |
| app/Http/Resources/JobResource.php | 1 | 1 | 0 | 0 | 0 | 0 |
| app/Mail/JobAppliedMail.php | 1 | 1 | 0 | 0 | 0 | 0 |
| app/Support/BooleanSearch.php | 4 | 3 | 0 | 0 | 0 | 1 |
| database/factories/ResumeAlertFactory.php | 1 | 0 | 0 | 0 | 1 | 0 |
| database/migrations/2026_02_16_103000_create_chat_tables.php | 1 | 0 | 0 | 0 | 0 | 1 |
| database/seeders/DatabaseSeeder.php | 34 | 13 | 0 | 0 | 21 | 0 |
| resources/js/App.vue | 23 | 23 | 0 | 0 | 0 | 0 |
| resources/js/components/SkillPicker.vue | 6 | 5 | 0 | 0 | 1 | 0 |
| resources/js/components/StatusBadge.vue | 6 | 1 | 0 | 0 | 0 | 5 |
| resources/js/components/job/JobCard.vue | 5 | 3 | 0 | 0 | 2 | 0 |
| resources/js/components/job/JobFilters.vue | 9 | 8 | 0 | 1 | 0 | 0 |
| resources/js/components/layout/Footer.vue | 7 | 7 | 0 | 0 | 0 | 0 |
| resources/js/services/api.js | 3 | 2 | 0 | 0 | 0 | 1 |
| resources/js/stores/auth.js | 5 | 3 | 0 | 2 | 0 | 0 |
| resources/js/stores/job.js | 4 | 3 | 0 | 1 | 0 | 0 |
| resources/js/views/AboutView.vue | 3 | 3 | 0 | 0 | 0 | 0 |
| resources/js/views/Auth/LoginView.vue | 8 | 6 | 2 | 0 | 0 | 0 |
| resources/js/views/Auth/RegisterView.vue | 12 | 10 | 2 | 0 | 0 | 0 |
| resources/js/views/ChatView.vue | 17 | 14 | 3 | 0 | 0 | 0 |
| resources/js/views/ContactView.vue | 8 | 7 | 0 | 1 | 0 | 0 |
| resources/js/views/Employer/CandidateMatch.vue | 10 | 9 | 1 | 0 | 0 | 0 |
| resources/js/views/Employer/CandidateSearch.vue | 10 | 9 | 1 | 0 | 0 | 0 |
| resources/js/views/Employer/EmployerDashboard.vue | 24 | 22 | 2 | 0 | 0 | 0 |
| resources/js/views/Employer/ResumeAlerts.vue | 19 | 15 | 4 | 0 | 0 | 0 |
| resources/js/views/HomeView.vue | 16 | 9 | 0 | 0 | 7 | 0 |
| resources/js/views/Jobs/JobCreate.vue | 30 | 21 | 9 | 0 | 0 | 0 |
| resources/js/views/Jobs/JobIndex.vue | 7 | 6 | 1 | 0 | 0 | 0 |
| resources/js/views/Jobs/JobShow.vue | 43 | 36 | 5 | 1 | 1 | 0 |
| resources/js/views/NotFoundView.vue | 6 | 4 | 0 | 0 | 2 | 0 |
| resources/js/views/Seeker/Profile.vue | 26 | 21 | 2 | 0 | 3 | 0 |
| resources/views/app.blade.php | 2 | 1 | 0 | 0 | 1 | 0 |
| resources/views/emails/job-applied.blade.php | 11 | 11 | 0 | 0 | 0 | 0 |
| routes/console.php | 1 | 0 | 0 | 0 | 1 | 0 |
| vendor/laravel/framework/src/Illuminate/Auth/Access/AuthorizationException.php | 1 | 1 | 0 | 0 | 0 | 0 |
| vendor/laravel/framework/src/Illuminate/Auth/AuthenticationException.php | 1 | 1 | 0 | 0 | 0 | 0 |
| vendor/laravel/framework/src/Illuminate/Database/Eloquent/ModelNotFoundException.php | 1 | 1 | 0 | 0 | 0 | 0 |
| vendor/laravel/framework/src/Illuminate/Foundation/Exceptions/Handler.php | 1 | 1 | 0 | 0 | 0 | 0 |
| vendor/laravel/framework/src/Illuminate/Foundation/Http/Middleware/PreventRequestForgery.php | 1 | 1 | 0 | 0 | 0 | 0 |
| vendor/laravel/framework/src/Illuminate/Routing/AbstractRouteCollection.php | 1 | 1 | 0 | 0 | 0 | 0 |
| vendor/laravel/framework/src/Illuminate/Routing/Middleware/ThrottleRequests.php | 1 | 1 | 0 | 0 | 0 | 0 |
| vendor/laravel/framework/src/Illuminate/Translation/lang/en/pagination.php | 2 | 0 | 0 | 0 | 2 | 0 |
| vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php | 1 | 0 | 1 | 0 | 0 | 0 |
| **total** | **427** | **336** | **33** | **7** | **43** | **8** |

## 4. The table

`file:line` is the first line of the text; `(+:N)` lists further lines holding fragments of the same sentence. The text column shows the English text with `{parameters}`; a trailing parenthesis explains what the code does today. Kinds: label, button, link, heading, text, empty, loading, error, success, placeholder, aria, sr-only, alt, confirm, plural, enum-label, validation, validation-attribute, mail, stored-default, lookup-data, server-text, format, framework.

### 4.1 Frontend: Vue and JS (279 rows)

| file:line | text | kind | proposed key | note |
|---|---|---|---|---|
| resources/js/App.vue:20 | Home | link | `nav.main.home` |  |
| resources/js/App.vue:21 | Find Jobs | link | `nav.main.find_jobs` |  |
| resources/js/App.vue:22 | About Us | link | `nav.main.about` |  |
| resources/js/App.vue:23 | Contact Us | link | `nav.main.contact` |  |
| resources/js/App.vue:32 | Global | aria | `nav.main.aria_label` |  |
| resources/js/App.vue:35 | Job Board | brand | `common.app.name` |  |
| resources/js/App.vue:40 | Open main menu | sr-only | `nav.menu.open` |  |
| resources/js/App.vue:56 | Log in | link | `nav.auth.login` |  |
| resources/js/App.vue:57 | Register | link | `nav.auth.register` |  |
| resources/js/App.vue:65 | Profile | link | `nav.user.profile` |  |
| resources/js/App.vue:66 | Messages | link | `nav.user.messages` |  |
| resources/js/App.vue:67 | Dashboard | link | `nav.user.dashboard` |  |
| resources/js/App.vue:68 | Post a Job | link | `nav.user.post_job` |  |
| resources/js/App.vue:69 | Log out | button | `nav.user.logout` |  |
| resources/js/App.vue:79 | Job Board | brand | `common.app.name` |  |
| resources/js/App.vue:82 | Close menu | sr-only | `nav.menu.close` |  |
| resources/js/App.vue:101 | Log in | link | `nav.auth.login` |  |
| resources/js/App.vue:102 | Register | link | `nav.auth.register` |  |
| resources/js/App.vue:108 | Profile | link | `nav.user.profile` |  |
| resources/js/App.vue:109 | Messages | link | `nav.user.messages` |  |
| resources/js/App.vue:110 | Dashboard | link | `nav.user.dashboard` |  |
| resources/js/App.vue:111 | Post a Job | link | `nav.user.post_job` |  |
| resources/js/App.vue:112 | Log out | button | `nav.user.logout` |  |
| resources/js/components/job/JobCard.vue:42 | {{ job.type }} | server-text | `lookups.job_types.{slug}` | DB name of the job type rendered verbatim |
| resources/js/components/job/JobCard.vue:45 | Salary not specified | label | `jobs.salary.not_specified` |  |
| resources/js/components/job/JobCard.vue:56 | View Details | link | `jobs.card.view_details` | the source text is "View Details →", the arrow is a glyph (aria-hidden) to replace by an icon |
| resources/js/components/job/JobFilters.vue:54 | Search | label | `jobs.filters.search` |  |
| resources/js/components/job/JobFilters.vue:59 | Keywords, companies... | placeholder | `jobs.filters.search_placeholder` |  |
| resources/js/components/job/JobFilters.vue:66 | Category | label | `jobs.fields.category` |  |
| resources/js/components/job/JobFilters.vue:72 | All Categories | label | `jobs.filters.all_categories` |  |
| resources/js/components/job/JobFilters.vue:74 | {{ cat.name }} | server-text | `lookups.categories.{slug}` | DB name of the category |
| resources/js/components/job/JobFilters.vue:81 | Job Type | label | `jobs.fields.job_type` |  |
| resources/js/components/job/JobFilters.vue:87 | All Types | label | `jobs.filters.all_types` |  |
| resources/js/components/job/JobFilters.vue:89 | {{ type.name }} | server-text | `lookups.job_types.{slug}` | DB name of the job type |
| resources/js/components/layout/Footer.vue:4 | Footer | aria | `nav.footer.aria_label` |  |
| resources/js/components/layout/Footer.vue:6 | Home | link | `nav.main.home` |  |
| resources/js/components/layout/Footer.vue:9 | Find Jobs | link | `nav.main.find_jobs` |  |
| resources/js/components/layout/Footer.vue:12 | About | link | `nav.footer.about` |  |
| resources/js/components/layout/Footer.vue:15 | Contact | link | `nav.footer.contact` |  |
| resources/js/components/layout/Footer.vue:21 | GitHub | sr-only | `nav.footer.github` |  |
| resources/js/components/layout/Footer.vue:27 | © {year} {app}, Inc. All rights reserved. | text | `nav.footer.copyright` | the year is the literal 2026, not computed |
| resources/js/components/SkillPicker.vue:14 | Skills | label | `skills.picker.label` |  |
| resources/js/components/SkillPicker.vue:22 | Type to search skills... | placeholder | `skills.picker.placeholder` |  |
| resources/js/components/SkillPicker.vue:55 | Could not search skills. | error | `skills.picker.search_failed` |  |
| resources/js/components/SkillPicker.vue:102 | No skills match "{query}". | empty | `skills.picker.no_match` |  |
| resources/js/components/SkillPicker.vue:109 | Remove {name} | aria | `skills.picker.remove` |  |
| resources/js/components/StatusBadge.vue:24 | {{ status }} | enum-label | `enums.application_status.{pending,reviewed,rejected,hired}` | raw enum value rendered as the label ("pending", "hired"); needs an explicit status->key map, not a template-literal key |
| resources/js/services/api.js:22 | Something went wrong. Please try again. | error | `common.errors.generic` |  |
| resources/js/services/api.js:24 | Could not reach the server. Check your connection and try again. | error | `common.errors.network` |  |
| resources/js/stores/auth.js:40 | Please check the form and try again. | error | `common.errors.check_form` |  |
| resources/js/stores/auth.js:43 | Your session expired. Please refresh the page and try again. | error | `common.errors.session_expired` |  |
| resources/js/stores/auth.js:45 | Something went wrong (HTTP {status}). Please try again. | error | `common.errors.generic_with_status` |  |
| resources/js/stores/job.js:35 | Failed to fetch jobs | error | `jobs.errors.load_failed` |  |
| resources/js/stores/job.js:54 | Failed to fetch job details | error | `jobs.errors.detail_load_failed` |  |
| resources/js/stores/job.js:69 | Failed to create job | error | `jobs.errors.create_failed` |  |
| resources/js/views/AboutView.vue:3 | About Us | heading | `about.title` |  |
| resources/js/views/AboutView.vue:6 | Welcome to Job Board! We are dedicated to connecting talented professionals with top companies. | text | `about.intro` |  |
| resources/js/views/AboutView.vue:9 | This is a placeholder for the About Us page content. | text | `about.placeholder` |  |
| resources/js/views/Auth/LoginView.vue:37 | Sign in to your account | heading | `auth.login.title` |  |
| resources/js/views/Auth/LoginView.vue:44 | {{ authStore.generalError }} | server-text | `errors.codes.*` | message text from the server or the store fallbacks |
| resources/js/views/Auth/LoginView.vue:49 | {{ errors[0] }} | server-text | `validation.*` | first Laravel validation message per field, English from the server |
| resources/js/views/Auth/LoginView.vue:54 | Email address | label | `auth.fields.email` |  |
| resources/js/views/Auth/LoginView.vue:62 | Password | label | `auth.fields.password` |  |
| resources/js/views/Auth/LoginView.vue:64 | Forgot password? | link | `auth.login.forgot_password` |  |
| resources/js/views/Auth/LoginView.vue:73 | Sign in | button | `auth.login.submit` |  |
| resources/js/views/Auth/LoginView.vue:78 (+:80) | Not a member? <link>Start a 14 day free trial</link> | text | `auth.login.no_account` | the sentence is split around a router-link; the target is the register page, there is no trial |
| resources/js/views/Auth/RegisterView.vue:40 | Create your account | heading | `auth.register.title` |  |
| resources/js/views/Auth/RegisterView.vue:47 | {{ authStore.generalError }} | server-text | `errors.codes.*` |  |
| resources/js/views/Auth/RegisterView.vue:52 | {{ errors[0] }} | server-text | `validation.*` |  |
| resources/js/views/Auth/RegisterView.vue:57 | Full Name | label | `auth.fields.name` |  |
| resources/js/views/Auth/RegisterView.vue:64 | Email address | label | `auth.fields.email` |  |
| resources/js/views/Auth/RegisterView.vue:71 | Password | label | `auth.fields.password` |  |
| resources/js/views/Auth/RegisterView.vue:78 | Confirm Password | label | `auth.fields.password_confirmation` |  |
| resources/js/views/Auth/RegisterView.vue:86 | I am a... | label | `auth.register.role_label` |  |
| resources/js/views/Auth/RegisterView.vue:88 | Job Seeker | enum-label | `enums.role.seeker` |  |
| resources/js/views/Auth/RegisterView.vue:89 | Employer | enum-label | `enums.role.employer` |  |
| resources/js/views/Auth/RegisterView.vue:95 | Register | button | `auth.register.submit` |  |
| resources/js/views/Auth/RegisterView.vue:100 (+:102) | Already have an account? <link>Sign in</link> | text | `auth.register.have_account` |  |
| resources/js/views/ChatView.vue:26 | toLocaleTimeString([] | format | `common.format.time` | uses the browser locale ([]), not the user's app locale |
| resources/js/views/ChatView.vue:45 | Failed to load messages. | error | `chat.errors.messages_load_failed` |  |
| resources/js/views/ChatView.vue:62 | Failed to load conversations. | error | `chat.errors.conversations_load_failed` |  |
| resources/js/views/ChatView.vue:83 | Failed to send message. | error | `chat.errors.send_failed` |  |
| resources/js/views/ChatView.vue:96 | Messages | heading | `chat.list.title` |  |
| resources/js/views/ChatView.vue:99 | Loading... | loading | `common.states.loading` |  |
| resources/js/views/ChatView.vue:100 | {{ error }} | server-text | `errors.codes.*` |  |
| resources/js/views/ChatView.vue:102 | No conversations yet. | empty | `chat.list.empty` |  |
| resources/js/views/ChatView.vue:120 | Re: {title} | label | `chat.list.regarding_short` |  |
| resources/js/views/ChatView.vue:144 | Regarding: {title} | label | `chat.window.regarding` |  |
| resources/js/views/ChatView.vue:152 | Loading messages... | loading | `chat.window.loading_messages` |  |
| resources/js/views/ChatView.vue:153 | {{ messagesError }} | server-text | `errors.codes.*` |  |
| resources/js/views/ChatView.vue:171 | {{ sendError }} | server-text | `errors.codes.*` |  |
| resources/js/views/ChatView.vue:173 | Type a message... | placeholder | `chat.composer.placeholder` |  |
| resources/js/views/ChatView.vue:173 | Message | aria | `chat.composer.aria_label` |  |
| resources/js/views/ChatView.vue:177 | Send | button | `chat.composer.send` |  |
| resources/js/views/ChatView.vue:183 | Select a conversation to start chatting | empty | `chat.window.select_prompt` |  |
| resources/js/views/ContactView.vue:21 | Contact Us | heading | `contact.title` |  |
| resources/js/views/ContactView.vue:24 | Thank you for contacting us! We'll get back to you soon. | success | `contact.thanks` |  |
| resources/js/views/ContactView.vue:25 | Send another message | button | `contact.send_another` |  |
| resources/js/views/ContactView.vue:30 | Name | label | `contact.fields.name` |  |
| resources/js/views/ContactView.vue:37 | Email | label | `contact.fields.email` |  |
| resources/js/views/ContactView.vue:44 | Message | label | `contact.fields.message` |  |
| resources/js/views/ContactView.vue:52 | Send Message | button | `contact.submit` |  |
| resources/js/views/Employer/CandidateMatch.vue:23 | Failed to load matching candidates. | error | `candidates.errors.match_failed` |  |
| resources/js/views/Employer/CandidateMatch.vue:34 | Candidate Matches for {job} | heading | `candidates.match.title` |  |
| resources/js/views/Employer/CandidateMatch.vue:34 | Job #{id} | label | `candidates.match.job_fallback` |  |
| resources/js/views/Employer/CandidateMatch.vue:36 | Seekers ranked by how many of the job's skills they have. | text | `candidates.match.subtitle` |  |
| resources/js/views/Employer/CandidateMatch.vue:37 | View job | link | `candidates.match.view_job` |  |
| resources/js/views/Employer/CandidateMatch.vue:40 | Loading matches... | loading | `candidates.match.loading` |  |
| resources/js/views/Employer/CandidateMatch.vue:42 | {{ error }} | server-text | `errors.codes.*` |  |
| resources/js/views/Employer/CandidateMatch.vue:45 | Showing the top {shown} of {total} candidates. | text | `candidates.match.showing_top` |  |
| resources/js/views/Employer/CandidateMatch.vue:53 | {count} matched skill \| {count} matched skills | plural | `candidates.fields.matched_skills` | today: "{count} Matched Skills" with no singular form |
| resources/js/views/Employer/CandidateMatch.vue:73 | No matching candidates found. Candidates are matched on the job's required skills. | empty | `candidates.match.empty` |  |
| resources/js/views/Employer/CandidateSearch.vue:24 | Failed to search candidates. | error | `candidates.errors.search_failed` |  |
| resources/js/views/Employer/CandidateSearch.vue:35 | Candidate Search | heading | `candidates.search.title` |  |
| resources/js/views/Employer/CandidateSearch.vue:40 | Keywords (Boolean Search) | label | `candidates.search.keywords_label` |  |
| resources/js/views/Employer/CandidateSearch.vue:44 | e.g. PHP AND Laravel | placeholder | `candidates.search.keywords_placeholder` |  |
| resources/js/views/Employer/CandidateSearch.vue:49 | Skills (Smart Search) | label | `candidates.search.skills_label` |  |
| resources/js/views/Employer/CandidateSearch.vue:54 | Search Candidates | button | `candidates.search.submit` |  |
| resources/js/views/Employer/CandidateSearch.vue:59 | Loading... | loading | `common.states.loading` |  |
| resources/js/views/Employer/CandidateSearch.vue:61 | {{ error }} | server-text | `errors.codes.*` |  |
| resources/js/views/Employer/CandidateSearch.vue:71 | {count} matched skill \| {count} matched skills | plural | `candidates.fields.matched_skills` |  |
| resources/js/views/Employer/CandidateSearch.vue:91 | No candidates found. | empty | `candidates.search.empty` |  |
| resources/js/views/Employer/EmployerDashboard.vue:40 | Please write a message first. | error | `chat.errors.message_required` |  |
| resources/js/views/Employer/EmployerDashboard.vue:57 | Failed to start chat. Please try again. | error | `chat.errors.start_failed` |  |
| resources/js/views/Employer/EmployerDashboard.vue:68 | Failed to load applications. | error | `applications.errors.employer_load_failed` |  |
| resources/js/views/Employer/EmployerDashboard.vue:80 | Employer Dashboard | heading | `employer.dashboard.title` |  |
| resources/js/views/Employer/EmployerDashboard.vue:82 | Candidate Search | link | `candidates.search.title` |  |
| resources/js/views/Employer/EmployerDashboard.vue:83 | Resume Alerts | link | `alerts.title` |  |
| resources/js/views/Employer/EmployerDashboard.vue:87 | Loading applications... | loading | `applications.list.loading` |  |
| resources/js/views/Employer/EmployerDashboard.vue:88 | {{ error }} | server-text | `errors.codes.*` |  |
| resources/js/views/Employer/EmployerDashboard.vue:92 | You haven't posted any jobs yet. | empty | `employer.dashboard.no_jobs` |  |
| resources/js/views/Employer/EmployerDashboard.vue:93 | Post your first job | link | `employer.dashboard.post_first_job` |  |
| resources/js/views/Employer/EmployerDashboard.vue:101 | {count} application \| {count} applications | plural | `applications.employer.count` | today: hand-rolled `Application{{ n !== 1 ? 's' : '' }}`; the extractor cannot see the suffix, added by hand |
| resources/js/views/Employer/EmployerDashboard.vue:105 | View Job | link | `employer.dashboard.view_job` |  |
| resources/js/views/Employer/EmployerDashboard.vue:106 | Find Candidates | link | `employer.dashboard.find_candidates` |  |
| resources/js/views/Employer/EmployerDashboard.vue:128 | Chat | button | `employer.dashboard.chat` |  |
| resources/js/views/Employer/EmployerDashboard.vue:131 | View Resume | link | `applications.employer.view_resume` |  |
| resources/js/views/Employer/EmployerDashboard.vue:136 | Cover Letter: | label | `applications.employer.cover_letter` |  |
| resources/js/views/Employer/EmployerDashboard.vue:142 | No applications received yet. | empty | `applications.employer.empty` |  |
| resources/js/views/Employer/EmployerDashboard.vue:157 | Start Conversation with {name} | heading | `chat.start.title` |  |
| resources/js/views/Employer/EmployerDashboard.vue:159 | Respond to their application for "{job}". | text | `chat.start.subtitle` |  |
| resources/js/views/Employer/EmployerDashboard.vue:160 | Message | aria | `chat.composer.aria_label` |  |
| resources/js/views/Employer/EmployerDashboard.vue:160 | Enter your message... | placeholder | `chat.start.placeholder` |  |
| resources/js/views/Employer/EmployerDashboard.vue:161 | {{ chatError }} | server-text | `errors.codes.*` |  |
| resources/js/views/Employer/EmployerDashboard.vue:166 | Send Message | button | `chat.start.submit` |  |
| resources/js/views/Employer/EmployerDashboard.vue:169 | Cancel | button | `common.actions.cancel` |  |
| resources/js/views/Employer/ResumeAlerts.vue:20 | Failed to load alerts. | error | `alerts.errors.load_failed` |  |
| resources/js/views/Employer/ResumeAlerts.vue:37 | Failed to create alert. | error | `alerts.errors.create_failed` |  |
| resources/js/views/Employer/ResumeAlerts.vue:44 | Delete this alert? | confirm | `alerts.confirm.delete` |  |
| resources/js/views/Employer/ResumeAlerts.vue:50 | Failed to delete alert. | error | `alerts.errors.delete_failed` |  |
| resources/js/views/Employer/ResumeAlerts.vue:59 | Resume Alerts | heading | `alerts.title` |  |
| resources/js/views/Employer/ResumeAlerts.vue:63 | Create New Alert | heading | `alerts.create.title` |  |
| resources/js/views/Employer/ResumeAlerts.vue:64 | {{ formError }} | server-text | `errors.codes.*` |  |
| resources/js/views/Employer/ResumeAlerts.vue:67 | Alert Name | label | `alerts.fields.name` |  |
| resources/js/views/Employer/ResumeAlerts.vue:70 | e.g. Senior PHP Devs | placeholder | `alerts.fields.name_placeholder` |  |
| resources/js/views/Employer/ResumeAlerts.vue:71 | {{ formErrors.name[0] }} | server-text | `validation.*` |  |
| resources/js/views/Employer/ResumeAlerts.vue:74 | Keywords | label | `alerts.fields.keywords` |  |
| resources/js/views/Employer/ResumeAlerts.vue:77 | e.g. Laravel, Vue, MySQL | placeholder | `alerts.fields.keywords_placeholder` |  |
| resources/js/views/Employer/ResumeAlerts.vue:78 | {{ formErrors.keywords[0] }} | server-text | `validation.*` |  |
| resources/js/views/Employer/ResumeAlerts.vue:82 | Create Alert | button | `alerts.create.submit` |  |
| resources/js/views/Employer/ResumeAlerts.vue:89 | {{ error }} | server-text | `errors.codes.*` |  |
| resources/js/views/Employer/ResumeAlerts.vue:90 | Loading... | loading | `common.states.loading` |  |
| resources/js/views/Employer/ResumeAlerts.vue:91 | No alerts configured. | empty | `alerts.list.empty` |  |
| resources/js/views/Employer/ResumeAlerts.vue:98 | Keywords: {keywords} | label | `alerts.list.keywords` |  |
| resources/js/views/Employer/ResumeAlerts.vue:100 | Delete | button | `common.actions.delete` |  |
| resources/js/views/HomeView.vue:26 | (decorative image: should become alt="") | alt | `home.hero.image_alt` |  |
| resources/js/views/HomeView.vue:29 | Find Your Dream Job Today | heading | `home.hero.title` |  |
| resources/js/views/HomeView.vue:30 | Discover thousands of job opportunities from top companies. Your next career move is just a click away. | text | `home.hero.subtitle` |  |
| resources/js/views/HomeView.vue:32 | Browse Jobs | link | `home.hero.browse_jobs` |  |
| resources/js/views/HomeView.vue:33 | Get Started | link | `home.hero.get_started` |  |
| resources/js/views/HomeView.vue:43 | Featured Jobs | heading | `home.featured.title` |  |
| resources/js/views/HomeView.vue:44 | Explore the latest opportunities hand-picked for you. | text | `home.featured.subtitle` |  |
| resources/js/views/HomeView.vue:50 | View all jobs | link | `home.featured.view_all` |  |
| resources/js/views/HomeView.vue:58 | Trusted by the world’s most innovative teams | heading | `home.trusted.title` |  |
| resources/js/views/Jobs/JobCreate.vue:38 | Could not load categories and job types. | error | `jobs.errors.options_load_failed` |  |
| resources/js/views/Jobs/JobCreate.vue:63 | Could not post the job. Please try again. | error | `jobs.form.submit_failed` |  |
| resources/js/views/Jobs/JobCreate.vue:73 | Post a New Job | heading | `jobs.form.title_new` |  |
| resources/js/views/Jobs/JobCreate.vue:78 | {{ submitError }} | server-text | `errors.codes.*` |  |
| resources/js/views/Jobs/JobCreate.vue:82 | Job Title | label | `jobs.fields.title` |  |
| resources/js/views/Jobs/JobCreate.vue:84 | e.g. Senior Software Engineer | placeholder | `jobs.fields.title_placeholder` |  |
| resources/js/views/Jobs/JobCreate.vue:85 | {{ errors.title[0] }} | server-text | `validation.*` |  |
| resources/js/views/Jobs/JobCreate.vue:91 | Company Name | label | `jobs.fields.company_name` |  |
| resources/js/views/Jobs/JobCreate.vue:93 | e.g. Acme Corp | placeholder | `jobs.fields.company_name_placeholder` |  |
| resources/js/views/Jobs/JobCreate.vue:94 | {{ errors.company_name[0] }} | server-text | `validation.*` |  |
| resources/js/views/Jobs/JobCreate.vue:101 | Category | label | `jobs.fields.category` |  |
| resources/js/views/Jobs/JobCreate.vue:104 | Select a category | label | `jobs.form.select_category` |  |
| resources/js/views/Jobs/JobCreate.vue:105 | {{ cat.name }} | server-text | `lookups.categories.{slug}` | DB name of the category |
| resources/js/views/Jobs/JobCreate.vue:107 | {{ errors.category_id[0] }} | server-text | `validation.*` |  |
| resources/js/views/Jobs/JobCreate.vue:113 | Job Type | label | `jobs.fields.job_type` |  |
| resources/js/views/Jobs/JobCreate.vue:116 | Select a job type | label | `jobs.form.select_job_type` |  |
| resources/js/views/Jobs/JobCreate.vue:117 | {{ type.name }} | server-text | `lookups.job_types.{slug}` | DB name of the job type |
| resources/js/views/Jobs/JobCreate.vue:119 | {{ errors.job_type_id[0] }} | server-text | `validation.*` |  |
| resources/js/views/Jobs/JobCreate.vue:126 | Location | label | `jobs.fields.location` |  |
| resources/js/views/Jobs/JobCreate.vue:128 | e.g. Remote, New York, NY | placeholder | `jobs.fields.location_placeholder` |  |
| resources/js/views/Jobs/JobCreate.vue:129 | {{ errors.location[0] }} | server-text | `validation.*` |  |
| resources/js/views/Jobs/JobCreate.vue:135 | Salary Range | label | `jobs.fields.salary_range` |  |
| resources/js/views/Jobs/JobCreate.vue:137 | e.g. $100k - $120k | placeholder | `jobs.fields.salary_placeholder` |  |
| resources/js/views/Jobs/JobCreate.vue:138 | {{ errors.salary_range[0] }} | server-text | `validation.*` |  |
| resources/js/views/Jobs/JobCreate.vue:144 | Job Description | label | `jobs.fields.description` |  |
| resources/js/views/Jobs/JobCreate.vue:147 | {{ errors.description[0] }} | server-text | `validation.*` |  |
| resources/js/views/Jobs/JobCreate.vue:153 | Required Skills | label | `jobs.fields.skills_required` |  |
| resources/js/views/Jobs/JobCreate.vue:154 | {{ errors.skills[0] }} | server-text | `validation.*` |  |
| resources/js/views/Jobs/JobCreate.vue:158 | Cancel | button | `common.actions.cancel` |  |
| resources/js/views/Jobs/JobCreate.vue:159 | Post Job | button | `jobs.form.submit` |  |
| resources/js/views/Jobs/JobIndex.vue:32 | Find Your Dream Job | heading | `jobs.index.title` |  |
| resources/js/views/Jobs/JobIndex.vue:40 | Loading jobs... | loading | `jobs.index.loading` |  |
| resources/js/views/Jobs/JobIndex.vue:44 | {{ jobStore.error }} | server-text | `errors.codes.*` |  |
| resources/js/views/Jobs/JobIndex.vue:57 | No jobs found matching your criteria. | empty | `jobs.index.empty` |  |
| resources/js/views/Jobs/JobIndex.vue:67 | Previous | button | `common.pagination.previous` |  |
| resources/js/views/Jobs/JobIndex.vue:70 | Page {current} of {last} | label | `common.pagination.page_of` |  |
| resources/js/views/Jobs/JobIndex.vue:77 | Next | button | `common.pagination.next` |  |
| resources/js/views/Jobs/JobShow.vue:74 | Please choose your resume (PDF, DOC or DOCX). | error | `applications.apply.errors.resume_required` |  |
| resources/js/views/Jobs/JobShow.vue:86 | Application submitted successfully! | success | `applications.apply.success` |  |
| resources/js/views/Jobs/JobShow.vue:91 | You have already applied for this job. | error | `applications.apply.errors.already_applied` |  |
| resources/js/views/Jobs/JobShow.vue:96 | This job is not accepting applications. | error | `applications.apply.errors.job_closed` |  |
| resources/js/views/Jobs/JobShow.vue:99 | Could not submit your application. Please try again. | error | `applications.apply.errors.submit_failed` |  |
| resources/js/views/Jobs/JobShow.vue:110 | Back to jobs | link | `jobs.show.back_to_jobs` |  |
| resources/js/views/Jobs/JobShow.vue:114 | Loading job... | loading | `jobs.show.loading` |  |
| resources/js/views/Jobs/JobShow.vue:118 | Job not found | heading | `jobs.show.not_found.title` |  |
| resources/js/views/Jobs/JobShow.vue:119 | This job may have been removed or the link is wrong. | text | `jobs.show.not_found.message` |  |
| resources/js/views/Jobs/JobShow.vue:120 | Browse all jobs | link | `jobs.show.not_found.browse` |  |
| resources/js/views/Jobs/JobShow.vue:124 | {{ jobStore.error }} | server-text | `errors.codes.*` |  |
| resources/js/views/Jobs/JobShow.vue:125 | Try again | button | `common.actions.try_again` |  |
| resources/js/views/Jobs/JobShow.vue:145 | {{ job.type }} | server-text | `lookups.job_types.{slug}` | DB name of the job type |
| resources/js/views/Jobs/JobShow.vue:146 | {{ job.category }} | server-text | `lookups.categories.{slug}` | DB name of the category |
| resources/js/views/Jobs/JobShow.vue:147 | Salary not specified | label | `jobs.salary.not_specified` |  |
| resources/js/views/Jobs/JobShow.vue:148 | Closed | enum-label | `enums.job_status.closed` |  |
| resources/js/views/Jobs/JobShow.vue:152 | Posted {time} | text | `jobs.show.posted` |  |
| resources/js/views/Jobs/JobShow.vue:157 | Job description | heading | `jobs.show.description_heading` |  |
| resources/js/views/Jobs/JobShow.vue:161 | Skills | heading | `jobs.show.skills_heading` |  |
| resources/js/views/Jobs/JobShow.vue:167 | No specific skills listed. | empty | `jobs.show.no_skills` |  |
| resources/js/views/Jobs/JobShow.vue:174 | Apply | heading | `applications.apply.title` |  |
| resources/js/views/Jobs/JobShow.vue:177 | You posted this job. | text | `jobs.show.owner.posted_by_you` |  |
| resources/js/views/Jobs/JobShow.vue:178 | View matching candidates | link | `jobs.show.owner.view_matches` |  |
| resources/js/views/Jobs/JobShow.vue:179 | View applications | link | `jobs.show.owner.view_applications` |  |
| resources/js/views/Jobs/JobShow.vue:182 | This job is closed and no longer accepts applications. | text | `applications.apply.closed` |  |
| resources/js/views/Jobs/JobShow.vue:186 (+:187) | <link>Log in to apply</link> for this job. | link | `applications.apply.guest_login` |  |
| resources/js/views/Jobs/JobShow.vue:190 (+:191) | New here? <link>Create an account</link> | text | `applications.apply.guest_register` |  |
| resources/js/views/Jobs/JobShow.vue:197 | You have applied for this job. | success | `applications.apply.applied` |  |
| resources/js/views/Jobs/JobShow.vue:198 | Status: {status} | label | `applications.apply.status_label` |  |
| resources/js/views/Jobs/JobShow.vue:199 | See all my applications | link | `applications.apply.see_all` |  |
| resources/js/views/Jobs/JobShow.vue:203 | {{ applyError }} | server-text | `errors.codes.*` | 409 message comes from the server |
| resources/js/views/Jobs/JobShow.vue:207 | {{ applyError }} | server-text | `errors.codes.*` |  |
| resources/js/views/Jobs/JobShow.vue:210 | Resume (PDF, DOC or DOCX, max {max} MB) | label | `applications.apply.resume_label` |  |
| resources/js/views/Jobs/JobShow.vue:213 | {{ fieldErrors.resume[0] }} | server-text | `validation.*` |  |
| resources/js/views/Jobs/JobShow.vue:217 | Cover letter (optional) | label | `applications.apply.cover_letter_label` |  |
| resources/js/views/Jobs/JobShow.vue:220 | {{ fieldErrors.cover_letter[0] }} | server-text | `validation.*` |  |
| resources/js/views/Jobs/JobShow.vue:225 | Submitting... | button | `applications.apply.submitting` |  |
| resources/js/views/Jobs/JobShow.vue:225 | Submit application | button | `applications.apply.submit` |  |
| resources/js/views/Jobs/JobShow.vue:230 | Employer accounts cannot apply to jobs. | text | `applications.apply.employer_note` |  |
| resources/js/views/Jobs/JobShow.vue:234 | About {name} | heading | `jobs.show.about_company` |  |
| resources/js/views/Jobs/JobShow.vue:237 | No company description yet. | empty | `companies.no_description` |  |
| resources/js/views/NotFoundView.vue:4 | Page not found | heading | `errors.not_found.title` |  |
| resources/js/views/NotFoundView.vue:5 | Sorry, we couldn't find the page you're looking for. | text | `errors.not_found.message` |  |
| resources/js/views/NotFoundView.vue:7 | Go back home | link | `errors.not_found.home` |  |
| resources/js/views/NotFoundView.vue:8 | Browse jobs | link | `errors.not_found.browse_jobs` |  |
| resources/js/views/Seeker/Profile.vue:25 | Failed to load your applications. | error | `profile.errors.applications_load_failed` |  |
| resources/js/views/Seeker/Profile.vue:49 | Profile updated successfully. | success | `profile.skills.saved` |  |
| resources/js/views/Seeker/Profile.vue:51 | Failed to update profile. | error | `profile.errors.update_failed` |  |
| resources/js/views/Seeker/Profile.vue:57 | toLocaleDateString(undefined | format | `common.format.date` | uses the browser locale (undefined), not the user's app locale |
| resources/js/views/Seeker/Profile.vue:64 | My Profile | heading | `profile.title` |  |
| resources/js/views/Seeker/Profile.vue:67 | Account | heading | `profile.account.title` |  |
| resources/js/views/Seeker/Profile.vue:70 | Employer at {company} | label | `profile.account.employer_at` | the " at {company}" part is conditional, so two keys or a vue-i18n `{company}` slot with a fallback form |
| resources/js/views/Seeker/Profile.vue:73 | Dashboard | link | `nav.user.dashboard` |  |
| resources/js/views/Seeker/Profile.vue:74 | Post a Job | link | `nav.user.post_job` |  |
| resources/js/views/Seeker/Profile.vue:75 | Candidate Search | link | `candidates.search.title` |  |
| resources/js/views/Seeker/Profile.vue:76 | Resume Alerts | link | `alerts.title` |  |
| resources/js/views/Seeker/Profile.vue:82 | Manage Skills | heading | `profile.skills.title` |  |
| resources/js/views/Seeker/Profile.vue:85 | {{ error }} | server-text | `errors.codes.*` |  |
| resources/js/views/Seeker/Profile.vue:87 | empty-text="No skills added yet." | empty | `profile.skills.empty` | prop passed to SkillPicker (attribute the extractor does not treat as text) |
| resources/js/views/Seeker/Profile.vue:87 | Add Skills | label | `profile.skills.picker_label` |  |
| resources/js/views/Seeker/Profile.vue:91 | Save Changes | button | `profile.skills.save` |  |
| resources/js/views/Seeker/Profile.vue:97 | My Applications | heading | `profile.applications.title` |  |
| resources/js/views/Seeker/Profile.vue:99 | Loading applications... | loading | `applications.list.loading` |  |
| resources/js/views/Seeker/Profile.vue:100 | {{ applicationsError }} | server-text | `errors.codes.*` |  |
| resources/js/views/Seeker/Profile.vue:102 | You haven't applied to any jobs yet. | empty | `profile.applications.empty` |  |
| resources/js/views/Seeker/Profile.vue:103 | Browse jobs | link | `profile.applications.browse_jobs` |  |
| resources/js/views/Seeker/Profile.vue:111 | Job no longer available | label | `profile.applications.job_unavailable` |  |
| resources/js/views/Seeker/Profile.vue:118 | Applied {date} | label | `profile.applications.applied_on` |  |

### 4.2 Backend PHP: controllers, middleware, mail class, support (57 rows)

| file:line | text | kind | proposed key | note |
|---|---|---|---|---|
| app/Http/Controllers/Api/ApplicationController.php:25 | User does not have a company profile. | error | `companies.errors.profile_required` |  |
| app/Http/Controllers/Api/ApplicationController.php:61 | This job is no longer accepting applications. | error | `applications.errors.job_closed` |  |
| app/Http/Controllers/Api/ApplicationController.php:65 | You have already applied for this job. | error | `applications.errors.already_applied` |  |
| app/Http/Controllers/Api/ApplicationController.php:69 | attribute "resume" | validation-attribute | `validation.attributes.resume` |  |
| app/Http/Controllers/Api/ApplicationController.php:70 | attribute "cover_letter" | validation-attribute | `validation.attributes.cover_letter` |  |
| app/Http/Controllers/Api/ApplicationController.php:90 | Application submitted successfully! | success | `applications.messages.submitted` |  |
| app/Http/Controllers/Api/AuthController.php:21 | attribute "name" | validation-attribute | `validation.attributes.name` |  |
| app/Http/Controllers/Api/AuthController.php:22 | attribute "email" | validation-attribute | `validation.attributes.email` |  |
| app/Http/Controllers/Api/AuthController.php:23 | attribute "password" | validation-attribute | `validation.attributes.password` | password_confirmation is derived from the `confirmed` rule |
| app/Http/Controllers/Api/AuthController.php:24 | attribute "role" | validation-attribute | `validation.attributes.role` |  |
| app/Http/Controllers/Api/AuthController.php:37 | {owner}'s Company | stored-default | `companies.defaults.name` | stored in companies.name (and slugged) for every new employer at register; the default must stay data, not a translation key, or use a neutral non-linguistic default |
| app/Http/Controllers/Api/AuthController.php:39 | Default company profile. | stored-default | `companies.defaults.description` |  |
| app/Http/Controllers/Api/AuthController.php:65 | The provided credentials do not match our records. | error | `auth.errors.invalid_credentials` |  |
| app/Http/Controllers/Api/AuthController.php:90 | Logged out successfully | success | `auth.messages.logged_out` |  |
| app/Http/Controllers/Api/CandidateController.php:23 | attribute "search" | validation-attribute | `validation.attributes.search` |  |
| app/Http/Controllers/Api/CandidateController.php:55 | You can only match candidates for your own jobs. | error | `candidates.errors.not_job_owner` |  |
| app/Http/Controllers/Api/ChatController.php:40 | attribute "seeker_id" | validation-attribute | `validation.attributes.seeker_id` |  |
| app/Http/Controllers/Api/ChatController.php:41 | attribute "job_listing_id" | validation-attribute | `validation.attributes.job_listing_id` |  |
| app/Http/Controllers/Api/ChatController.php:46 | attribute "message" | validation-attribute | `validation.attributes.message` |  |
| app/Http/Controllers/Api/ChatController.php:48 | The selected user is not a job seeker. | validation | `validation.custom.seeker_id.exists` |  |
| app/Http/Controllers/Api/ChatController.php:49 | The selected job does not belong to your company. | validation | `validation.custom.job_listing_id.exists` |  |
| app/Http/Controllers/Api/ChatController.php:75 | You are not part of this conversation. | error | `chat.errors.not_participant` |  |
| app/Http/Controllers/Api/ChatController.php:91 | You are not part of this conversation. | error | `chat.errors.not_participant` |  |
| app/Http/Controllers/Api/ChatController.php:95 | attribute "content" | validation-attribute | `validation.attributes.content` |  |
| app/Http/Controllers/Api/CompanyController.php:38 | You already have a company profile. | error | `companies.errors.already_exists` |  |
| app/Http/Controllers/Api/CompanyController.php:55 | You can only edit your own company. | error | `companies.errors.not_owner` |  |
| app/Http/Controllers/Api/CompanyController.php:73 | attribute "name" | validation-attribute | `validation.attributes.name` |  |
| app/Http/Controllers/Api/CompanyController.php:74 | attribute "description" | validation-attribute | `validation.attributes.description` |  |
| app/Http/Controllers/Api/CompanyController.php:75 | attribute "website" | validation-attribute | `validation.attributes.website` |  |
| app/Http/Controllers/Api/CompanyController.php:76 | attribute "logo" | validation-attribute | `validation.attributes.logo` |  |
| app/Http/Controllers/Api/JobController.php:51 | Default company profile. | stored-default | `companies.defaults.description` |  |
| app/Http/Controllers/Api/JobController.php:91 | You can only edit your own job listings. | error | `jobs.errors.edit_forbidden` |  |
| app/Http/Controllers/Api/JobController.php:111 | You can only delete your own job listings. | error | `jobs.errors.delete_forbidden` |  |
| app/Http/Controllers/Api/JobController.php:116 | Job deleted successfully | success | `jobs.messages.deleted` |  |
| app/Http/Controllers/Api/ProfileController.php:18 | attribute "skills" | validation-attribute | `validation.attributes.skills` |  |
| app/Http/Controllers/Api/ProfileController.php:26 | Skills updated successfully. | success | `profile.messages.skills_updated` |  |
| app/Http/Controllers/Api/ResumeAlertController.php:24 | attribute "name" | validation-attribute | `validation.attributes.name` |  |
| app/Http/Controllers/Api/ResumeAlertController.php:25 | attribute "keywords" | validation-attribute | `validation.attributes.keywords` |  |
| app/Http/Controllers/Api/ResumeAlertController.php:26 | attribute "search_criteria" | validation-attribute | `validation.attributes.search_criteria` |  |
| app/Http/Controllers/Api/ResumeAlertController.php:37 | You can only delete your own alerts. | error | `alerts.errors.not_owner` |  |
| app/Http/Controllers/Api/SkillController.php:18 | attribute "query" | validation-attribute | `validation.attributes.query` |  |
| app/Http/Controllers/Api/SkillController.php:32 | attribute "name" | validation-attribute | `validation.attributes.name` |  |
| app/Http/Middleware/EnsureUserHasRole.php:18 | This action is only available to {role}s. | error | `errors.role_required.employer` | dynamic key: employers or seekers; replace the interpolation by two explicit keys errors.role_required.employer and errors.role_required.seeker |
| app/Http/Requests/StoreJobRequest.php:28 | attribute "title" | validation-attribute | `validation.attributes.title` |  |
| app/Http/Requests/StoreJobRequest.php:29 | attribute "company_name" | validation-attribute | `validation.attributes.company_name` |  |
| app/Http/Requests/StoreJobRequest.php:30 | attribute "description" | validation-attribute | `validation.attributes.description` |  |
| app/Http/Requests/StoreJobRequest.php:31 | attribute "location" | validation-attribute | `validation.attributes.location` |  |
| app/Http/Requests/StoreJobRequest.php:32 | attribute "salary_range" | validation-attribute | `validation.attributes.salary_range` |  |
| app/Http/Requests/StoreJobRequest.php:33 | attribute "category_id" | validation-attribute | `validation.attributes.category_id` |  |
| app/Http/Requests/StoreJobRequest.php:34 | attribute "job_type_id" | validation-attribute | `validation.attributes.job_type_id` |  |
| app/Http/Requests/StoreJobRequest.php:35 | attribute "skills" | validation-attribute | `validation.attributes.skills` |  |
| app/Http/Requests/UpdateJobRequest.php:32 | attribute "status" | validation-attribute | `validation.attributes.status` |  |
| app/Http/Resources/JobResource.php:29 | created_at: "2 hours ago" | format | `common.format.relative_time` | relative time built on the server in the app locale (English today); the same payload also carries posted_at (ISO 8601, line 30), so the client can format it with Intl.RelativeTimeFormat and the server field can be dropped; pinned by tests/Feature/JobTest.php:154 and tests/Unit/JobResourceTest.php:59 (assert 'ago') |
| app/Mail/JobAppliedMail.php:29 | New Job Application: {title} | mail | `mail.job_applied.subject` |  |
| app/Support/BooleanSearch.php:32 | query-syntax keyword OR (case-insensitive); keep English, optionally accept localized aliases | syntax-token | `search.operators.or` |  |
| app/Support/BooleanSearch.php:39 | query-syntax keyword AND | syntax-token | `search.operators.and` |  |
| app/Support/BooleanSearch.php:42 | query-syntax keyword NOT | syntax-token | `search.operators.not` |  |

### 4.3 Blade: views and mail template (12 rows)

| file:line | text | kind | proposed key | note |
|---|---|---|---|---|
| resources/views/app.blade.php:7 | <title>{{ config('app.name') }}</title> | title | `common.app.name` | the only document title; no per-route titles exist (no document.title anywhere in resources/js) |
| resources/views/emails/job-applied.blade.php:2 | # New Job Application Received | mail | `mail.job_applied.title` |  |
| resources/views/emails/job-applied.blade.php:4 | Hello {{ $application->job->company->user->name }}, | mail | `mail.job_applied.greeting` | Hello {name}, |
| resources/views/emails/job-applied.blade.php:6 | You have received a new application for the position of **{{ $application->job->title }}**. | mail | `mail.job_applied.intro` | You have received a new application for the position of **{title}**. |
| resources/views/emails/job-applied.blade.php:8 | **Applicant Details:** | mail | `mail.job_applied.applicant_heading` |  |
| resources/views/emails/job-applied.blade.php:10 | - **Name:** {{ $application->user->name }} | mail | `mail.job_applied.name_label` |  |
| resources/views/emails/job-applied.blade.php:11 | - **Email:** {{ $application->user->email }} | mail | `mail.job_applied.email_label` |  |
| resources/views/emails/job-applied.blade.php:13 | **Cover Letter:** | mail | `mail.job_applied.cover_letter_label` |  |
| resources/views/emails/job-applied.blade.php:15 | {{ $application->cover_letter ?? 'No cover letter provided.' }} | mail | `mail.job_applied.no_cover_letter` |  |
| resources/views/emails/job-applied.blade.php:17 | You can view the full application and resume in your dashboard. | mail | `mail.job_applied.dashboard_hint` |  |
| resources/views/emails/job-applied.blade.php:20 | View Applications | mail | `mail.job_applied.button` |  |
| resources/views/emails/job-applied.blade.php:23 | Thanks,<br> | mail | `mail.signature.thanks` |  |

### 4.4 Database: lookup, seed and default data (13 rows)

| file:line | text | kind | proposed key | note |
|---|---|---|---|---|
| database/seeders/DatabaseSeeder.php:22 | Full-time | lookup-data | `lookups.job_types.full-time` |  |
| database/seeders/DatabaseSeeder.php:22 | Part-time | lookup-data | `lookups.job_types.part-time` |  |
| database/seeders/DatabaseSeeder.php:22 | Contract | lookup-data | `lookups.job_types.contract` |  |
| database/seeders/DatabaseSeeder.php:22 | Freelance | lookup-data | `lookups.job_types.freelance` |  |
| database/seeders/DatabaseSeeder.php:22 | Remote | lookup-data | `lookups.job_types.remote` |  |
| database/seeders/DatabaseSeeder.php:29 | Engineering | lookup-data | `lookups.categories.engineering` |  |
| database/seeders/DatabaseSeeder.php:29 | Design | lookup-data | `lookups.categories.design` |  |
| database/seeders/DatabaseSeeder.php:29 | Marketing | lookup-data | `lookups.categories.marketing` |  |
| database/seeders/DatabaseSeeder.php:29 | Sales | lookup-data | `lookups.categories.sales` |  |
| database/seeders/DatabaseSeeder.php:29 | Product | lookup-data | `lookups.categories.product` |  |
| database/seeders/DatabaseSeeder.php:29 | Customer Support | lookup-data | `lookups.categories.customer-support` |  |
| database/seeders/DatabaseSeeder.php:29 | Finance | lookup-data | `lookups.categories.finance` |  |
| database/seeders/DatabaseSeeder.php:29 | HR | lookup-data | `lookups.categories.hr` |  |

### 4.5 Framework-originated strings that reach users (not in the repository, owned by vendor/) (8 rows)

| file:line | text | kind | proposed key | note |
|---|---|---|---|---|
| vendor/laravel/framework/src/Illuminate/Auth/Access/AuthorizationException.php:32 | This action is unauthorized. | framework | `errors.codes.forbidden` | default 403 body message once Policies/Gates replace the role-specific strings |
| vendor/laravel/framework/src/Illuminate/Auth/AuthenticationException.php:37 | Unauthenticated. | framework | `errors.codes.unauthenticated` | 401 body message, pinned by tests/Feature/AuthTest.php:216,275 |
| vendor/laravel/framework/src/Illuminate/Database/Eloquent/ModelNotFoundException.php:42 | No query results for model [{model}] | framework | `errors.codes.not_found` | 404 body for every findOrFail/firstOrFail; leaks the model class name even with APP_DEBUG=false |
| vendor/laravel/framework/src/Illuminate/Foundation/Exceptions/Handler.php:1103 | Server Error | framework | `errors.codes.server_error` | 500 body when APP_DEBUG=false |
| vendor/laravel/framework/src/Illuminate/Foundation/Http/Middleware/PreventRequestForgery.php:107 | CSRF token mismatch. | framework | `errors.codes.csrf_mismatch` | 419 body; the SPA shows its own 419 text (stores/auth.js:43) |
| vendor/laravel/framework/src/Illuminate/Routing/AbstractRouteCollection.php:44 | The route {path} could not be found. | framework | `errors.codes.route_not_found` | 404 body for unknown /api/* routes |
| vendor/laravel/framework/src/Illuminate/Routing/Middleware/ThrottleRequests.php:249 | Too Many Attempts. | framework | `errors.codes.too_many_requests` | will appear once rate limiters are added (none exist today) |
| vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php:1 | the whole validation message catalogue (about 100 messages) | framework | `validation.*` | the whole validation message catalogue (about 100 messages) is served from the framework's English file; there is no lang/ directory in the project |

## 5. Not translated, with the reason

### 5.1 Log messages (keep English, structured context; never shown to users)

| file:line | text | note |
|---|---|---|
| app/Http/Controllers/Api/ApplicationController.php:85 | Failed to send job application email: | Log::error('Failed to send job application email: '.$e->getMessage()); keep English, move to structured context |
| resources/js/components/job/JobFilters.vue:29 | Error fetching filter options |  |
| resources/js/stores/auth.js:77 | Logout failed |  |
| resources/js/stores/auth.js:90 | Fetch user failed: |  |
| resources/js/stores/job.js:37 | Error fetching jobs: |  |
| resources/js/views/ContactView.vue:14 | Form submitted: | logs the whole form (name, email, message) to the console |
| resources/js/views/Jobs/JobShow.vue:52 | Failed to load your applications |  |

### 5.2 Literals that must not become keys

| file:line | text | kind | reason |
|---|---|---|---|
| app/Http/Controllers/Api/AuthController.php:38 | 's Company | stored-default | the company slug is derived from the same English string, so a translated default would change slugs |
| database/factories/ResumeAlertFactory.php:24 | PHP AND Laravel | seed-data | sample boolean query for tests |
| database/seeders/DatabaseSeeder.php:37 | Test Employer | seed-data | test account name |
| database/seeders/DatabaseSeeder.php:44 | Tech Corp | seed-data | test company name |
| database/seeders/DatabaseSeeder.php:65 | PHP | seed-data | skill names are proper nouns / user-created data, not translated |
| database/seeders/DatabaseSeeder.php:65 | Laravel | seed-data | skill name |
| database/seeders/DatabaseSeeder.php:65 | Vue.js | seed-data | skill name |
| database/seeders/DatabaseSeeder.php:65 | React | seed-data | skill name |
| database/seeders/DatabaseSeeder.php:65 | JavaScript | seed-data | skill name |
| database/seeders/DatabaseSeeder.php:65 | HTML | seed-data | skill name |
| database/seeders/DatabaseSeeder.php:65 | CSS | seed-data | skill name |
| database/seeders/DatabaseSeeder.php:65 | Tailwind | seed-data | skill name |
| database/seeders/DatabaseSeeder.php:65 | MySQL | seed-data | skill name |
| database/seeders/DatabaseSeeder.php:65 | Node.js | seed-data | skill name |
| database/seeders/DatabaseSeeder.php:65 | Python | seed-data | skill name |
| database/seeders/DatabaseSeeder.php:65 | Django | seed-data | skill name |
| database/seeders/DatabaseSeeder.php:65 | Git | seed-data | skill name |
| database/seeders/DatabaseSeeder.php:65 | Docker | seed-data | skill name |
| database/seeders/DatabaseSeeder.php:65 | AWS | seed-data | skill name |
| database/seeders/DatabaseSeeder.php:75 | Test Seeker | seed-data | test account name |
| database/seeders/DatabaseSeeder.php:79 | PHP | seed-data | skill name |
| database/seeders/DatabaseSeeder.php:79 | Laravel | seed-data | skill name |
| database/seeders/DatabaseSeeder.php:79 | Vue.js | seed-data | skill name |
| resources/js/components/job/JobCard.vue:14 | ... | glyph | ellipsis appended after a 150-char cut; replace by CSS line-clamp (the card already has line-clamp-2) or a server-built excerpt |
| resources/js/components/job/JobCard.vue:54 | {{ job.created_at }} | server-text | server-built English "2 hours ago" (diffForHumans); client must format posted_at (ISO 8601) with Intl.RelativeTimeFormat |
| resources/js/components/SkillPicker.vue:109 | × | glyph | multiplication sign used as a close icon; replace by an icon component with aria-hidden |
| resources/js/views/HomeView.vue:14 | TechCorp | demo-data | placeholder company name, proper noun (replace by DB-backed featured companies; not translated) |
| resources/js/views/HomeView.vue:15 | InnovateX | demo-data | placeholder company name, proper noun |
| resources/js/views/HomeView.vue:16 | GreenEnergy | demo-data | placeholder company name, proper noun |
| resources/js/views/HomeView.vue:17 | FinanceFlow | demo-data | placeholder company name, proper noun |
| resources/js/views/HomeView.vue:18 | HealthPlus | demo-data | placeholder company name, proper noun |
| resources/js/views/HomeView.vue:33 | → | glyph | arrow glyph (aria-hidden span); direction must flip in RTL, use an icon |
| resources/js/views/HomeView.vue:50 | → | glyph | arrow glyph (aria-hidden span) |
| resources/js/views/Jobs/JobShow.vue:152 | {{ job.created_at }} | server-text | server-built English relative time; use posted_at already on the same <time datetime> |
| resources/js/views/NotFoundView.vue:3 | 404 | glyph | HTTP status code shown as a decorative figure; keep as a literal |
| resources/js/views/NotFoundView.vue:8 | → | glyph | arrow entity (aria-hidden span) |
| resources/js/views/Seeker/Profile.vue:68 | · | glyph | middle dot separator between name and email |
| resources/js/views/Seeker/Profile.vue:84 | {{ message }} | server-text | success message taken from the server response (response.data.message) with a client fallback |
| resources/js/views/Seeker/Profile.vue:113 | · | glyph | middle dot separator between company and location |
| resources/views/app.blade.php:2 | <html lang="{{ str_replace('_', '-', app()->getLocale()) }}"> | meta | lang attribute follows app()->getLocale(); no dir attribute (RTL gap) |
| routes/console.php:8 | Display an inspiring quote | dev | artisan command description (developer-facing only) |
| vendor/laravel/framework/src/Illuminate/Translation/lang/en/pagination.php:16 | &laquo; Previous | framework | appears as links[].label / meta.links[].label in every paginator payload (HTML entity inside JSON); the SPA never reads links; drop it from responses |
| vendor/laravel/framework/src/Illuminate/Translation/lang/en/pagination.php:17 | Next &raquo; | framework | same |

### 5.3 Extractor false positives (listed so the count is auditable)

| file:line | text | reason |
|---|---|---|
| app/Support/BooleanSearch.php:98 | LIKE ? ESCAPE '\\' | SQL fragment, not text |
| database/migrations/2026_02_16_103000_create_chat_tables.php:17 | set null | SQL onDelete action, not text |
| resources/js/components/StatusBadge.vue:13 | bg-yellow-100 text-yellow-800 | Tailwind class list, not text |
| resources/js/components/StatusBadge.vue:14 | bg-blue-100 text-blue-800 | Tailwind class list, not text |
| resources/js/components/StatusBadge.vue:15 | bg-red-100 text-red-800 | Tailwind class list, not text |
| resources/js/components/StatusBadge.vue:16 | bg-green-100 text-green-800 | Tailwind class list, not text |
| resources/js/components/StatusBadge.vue:19 | bg-gray-100 text-gray-800 | Tailwind class list, not text |
| resources/js/services/api.js:12 | XMLHttpRequest | HTTP header value, not text |

## 6. Dedup map (one key, several places)

Keys used by more than one occurrence. These are the shared strings that must live in one place so the 11 locales translate them once.

| key | uses | where |
|---|---|---|
| `validation.attributes.name` | 4 | app/Http/Controllers/Api/AuthController.php:21, app/Http/Controllers/Api/CompanyController.php:73, app/Http/Controllers/Api/ResumeAlertController.php:24, app/Http/Controllers/Api/SkillController.php:32 |
| `lookups.job_types.{slug}` | 4 | components/job/JobCard.vue:42, components/job/JobFilters.vue:89, views/Jobs/JobCreate.vue:117, views/Jobs/JobShow.vue:145 |
| `common.app.name` | 3 | App.vue:35, App.vue:79, resources/views/app.blade.php:7 |
| `nav.user.dashboard` | 3 | App.vue:67, App.vue:110, views/Seeker/Profile.vue:73 |
| `nav.user.post_job` | 3 | App.vue:68, App.vue:111, views/Seeker/Profile.vue:74 |
| `lookups.categories.{slug}` | 3 | components/job/JobFilters.vue:74, views/Jobs/JobCreate.vue:105, views/Jobs/JobShow.vue:146 |
| `common.states.loading` | 3 | views/ChatView.vue:99, views/Employer/CandidateSearch.vue:59, views/Employer/ResumeAlerts.vue:90 |
| `candidates.search.title` | 3 | views/Employer/CandidateSearch.vue:35, views/Employer/EmployerDashboard.vue:82, views/Seeker/Profile.vue:75 |
| `alerts.title` | 3 | views/Employer/EmployerDashboard.vue:83, views/Employer/ResumeAlerts.vue:59, views/Seeker/Profile.vue:76 |
| `companies.defaults.description` | 2 | app/Http/Controllers/Api/AuthController.php:39, app/Http/Controllers/Api/JobController.php:51 |
| `chat.errors.not_participant` | 2 | app/Http/Controllers/Api/ChatController.php:75, app/Http/Controllers/Api/ChatController.php:91 |
| `validation.attributes.description` | 2 | app/Http/Controllers/Api/CompanyController.php:74, app/Http/Requests/StoreJobRequest.php:30 |
| `validation.attributes.skills` | 2 | app/Http/Controllers/Api/ProfileController.php:18, app/Http/Requests/StoreJobRequest.php:35 |
| `nav.main.home` | 2 | App.vue:20, components/layout/Footer.vue:6 |
| `nav.main.find_jobs` | 2 | App.vue:21, components/layout/Footer.vue:9 |
| `nav.auth.login` | 2 | App.vue:56, App.vue:101 |
| `nav.auth.register` | 2 | App.vue:57, App.vue:102 |
| `nav.user.profile` | 2 | App.vue:65, App.vue:108 |
| `nav.user.messages` | 2 | App.vue:66, App.vue:109 |
| `nav.user.logout` | 2 | App.vue:69, App.vue:112 |
| `jobs.salary.not_specified` | 2 | components/job/JobCard.vue:45, views/Jobs/JobShow.vue:147 |
| `jobs.fields.category` | 2 | components/job/JobFilters.vue:66, views/Jobs/JobCreate.vue:101 |
| `jobs.fields.job_type` | 2 | components/job/JobFilters.vue:81, views/Jobs/JobCreate.vue:113 |
| `auth.fields.email` | 2 | views/Auth/LoginView.vue:54, views/Auth/RegisterView.vue:64 |
| `auth.fields.password` | 2 | views/Auth/LoginView.vue:62, views/Auth/RegisterView.vue:71 |
| `chat.composer.aria_label` | 2 | views/ChatView.vue:173, views/Employer/EmployerDashboard.vue:160 |
| `candidates.fields.matched_skills` | 2 | views/Employer/CandidateMatch.vue:53, views/Employer/CandidateSearch.vue:71 |
| `applications.list.loading` | 2 | views/Employer/EmployerDashboard.vue:87, views/Seeker/Profile.vue:99 |
| `common.actions.cancel` | 2 | views/Employer/EmployerDashboard.vue:169, views/Jobs/JobCreate.vue:158 |

### 6.1 Same English text under different keys (decide: merge or keep context-specific)

| English text | keys |
|---|---|
| You have already applied for this job. | `applications.errors.already_applied`, `applications.apply.errors.already_applied` |
| Application submitted successfully! | `applications.messages.submitted`, `applications.apply.success` |
| About Us | `nav.main.about`, `about.title` |
| Contact Us | `nav.main.contact`, `contact.title` |
| Register | `nav.auth.register`, `auth.register.submit` |
| Messages | `nav.user.messages`, `chat.list.title` |
| Skills | `skills.picker.label`, `jobs.show.skills_heading` |
| Message | `chat.composer.aria_label`, `contact.fields.message` |
| Send Message | `contact.submit`, `chat.start.submit` |
| Browse jobs | `errors.not_found.browse_jobs`, `profile.applications.browse_jobs` |


## 7. What the extractors cannot express: decisions the migration must make

1. **Server messages become codes, the SPA maps codes to keys.** Today the SPA shows whatever English sentence the server sent (`stores/auth.js:40-45`, `JobShow.vue:91,203`, every `{{ error }}` row marked `errors.codes.*` or `validation.*` in section 4.1). The central error format of Stage 1 keeps the top-level `message` (translated by the request locale) and adds a machine `code`; the SPA keys its own text on `code`. The 409/403/401 sentences are pinned verbatim by `assertExactJson` tests (see `test-contract.md`), so Stage 1 must keep the English `lang/en` values byte-identical to today's sentences.
2. **Client/server duplicates (section 6.1).** `applications.errors.already_applied` (ApplicationController.php:65) and `applications.apply.errors.already_applied` (JobShow.vue:91) are the same sentence, as are the "submitted successfully" pair. Decision: one code (`application.already_applied`, `application.submitted`), one key per side only if the wording must differ.
3. **Plurals.** Three sites: CandidateMatch.vue:53, CandidateSearch.vue:71 ("Matched Skills" with no singular form) and EmployerDashboard.vue:101 (hand-rolled `'s'`). English has 2 forms; ru, uk, pl, lt and lv need the CLDR few/many (lt also "other" for decimals) forms. Use vue-i18n pipe syntax with the plural rule per locale registered, and `trans_choice` on the server. "Page {current} of {last}" (JobIndex.vue:70) is a number-in-sentence, not a plural. German, French, Spanish, Italian, Estonian use 2 forms (fr treats 0 and 1 as singular).
4. **Formatting is a locale concern, not a string.** `toLocaleTimeString([])` (ChatView.vue:26) and `toLocaleDateString(undefined)` (Profile.vue:57) use the browser locale rather than the user's chosen locale; `JobResource.php:29` builds "2 hours ago" on the server. Decision: the client formats `posted_at` and message timestamps with `Intl.DateTimeFormat` / `Intl.RelativeTimeFormat` in the active locale; `created_at` (diffForHumans) is dropped from the Resource once no consumer needs it (the tests that pin it are listed in `test-contract.md`).
5. **Salary text is data.** `salary_range` is a free string (`StoreJobRequest.php:32`), placeholder "e.g. $100k - $120k" (JobCreate.vue:137). Currency and number formatting cannot be translated; the placeholder can. Structured salary fields are listed as "not built" in `plan.md`.
6. **Lookup names (categories, job types).** The tables carry a unique `slug` (`database/migrations/2026_01_28_095237_create_job_board_tables.php:27` and `:34`) and the seeder creates 5 job types and 8 categories (DatabaseSeeder.php:22,29). Decision: keep `name` as the English fallback and translate through `lookups.categories.{slug}` / `lookups.job_types.{slug}` on the client and in the Resource; unknown slugs (admin-created in future) fall back to `name`. Skill names, company names, job titles and descriptions are user content and are never translated.
7. **Stored defaults.** Register writes `"{owner}'s Company"` and "Default company profile." into the database for every new employer (AuthController.php:37-39, JobController.php:51). Those are data written in the language of the request at that moment. Decision: store NULL/empty for the description and a neutral name, render a localized placeholder at read time, so the stored value is not a hidden English string. Existing rows need a data migration only if the owner wants to clean them.
8. **Enum labels.** `StatusBadge.vue:24` prints the raw enum value ("pending", "hired") and `JobShow.vue:198` prints "Status: {status}" the same way. The key list `enums.application_status.{pending,reviewed,rejected,hired}`, `enums.job_status.{active,closed}`, `enums.role.{seeker,employer}` must be an explicit map (never a template literal key), so unused keys and missing keys are both detectable by a lint rule.
9. **Validation catalogue and attribute names.** The project has no `lang/` directory (checked: `ls lang` fails), so Laravel serves the framework's English files. 11 locales means publishing `lang/<locale>/{validation,auth,passwords,pagination}.php` for every locale (Laravel itself ships only `en`) plus the attribute names listed in section 4.2 (30 occurrences, 25 distinct names after dedup). The `pagination.php` values contain HTML entities (`&laquo; Previous`) and appear in JSON as `links[].label`; drop `links` from the Resources instead of translating them.
10. **Mail.** `JobAppliedMail.php:29` and `resources/views/emails/job-applied.blade.php` are English only and the recipient's locale (the employer) differs from the request's locale (the applicant). The mail must be rendered with `->locale($employer->locale)` and, once queued, implement `HasLocalePreference`. User-supplied text (applicant name, job title, cover letter) is interpolated into Markdown at lines 4, 6, 10, 11, 15 and must be escaped there (inventory.md, section 11).
11. **Logs stay English** (section 5.1) with structured context instead of concatenated messages; `Log::error('...'.$e->getMessage())` at ApplicationController.php:85 is pinned by a test (see `test-contract.md`).
12. **`document.title` is absent everywhere.** `app.blade.php:7` renders `config('app.name')` only (pinned by `tests/Feature/WebRoutesTest.php:22`), and there is no per-route title in the router or any view. The i18n foundation must add `meta.title` per route (new keys, not in this table because no string exists today), announce route changes to assistive technology, and keep the `<title>` Blade output byte-identical for the pinned test.
13. **`lang` and `dir`.** `app.blade.php:2` sets `lang` from the app locale but no `dir`. RTL is infrastructure only (decision from the owner: no RTL locale among the 11); a `dir` attribute and logical CSS properties are tested with a pseudo-locale fixture.
14. **Strings that do not exist yet but will be required** (kept out of the counts): route titles, form field error summaries, "skip to content", toast messages, empty/error states for the new views, cookie/legal pages, 404/500 pages beyond NotFoundView, the language switcher labels (each language's endonym, never translated).

## 8. Reproducibility

The extractors and key map used to build this file are not part of the repository (scratch files outside the project). To re-run the audit independently: parse every `resources/js/**/*.{vue,js}` with `@vue/compiler-sfc` and `@babel/parser` and every PHP file with `token_get_all`, then filter strings containing a letter and either a space or an initial capital. The totals in section 1 are computed by the generator from the rows, not typed by hand.
