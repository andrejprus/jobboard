# JobBoard cabinet task register

## Current request

Implement the three JobBoard workspaces described in the owner specification, including separate navigation, statistics, settings and server-enforced access. The target model retains the full requested behavior and all numbered sections. [Target model](target-model.md)

At intake, the current worktree already contained audience identities, four layouts and route scaffolding, admin abilities, settings schemas and audit primitives. The initial versioned route files contained no endpoints. Acceptance is tracked in the local unlazy scope `jobboard-cabinets`.

## Work log

- 2026-12-09. Recorded the target, inherited foundation and independent audience ownership before implementation.
- 2026-12-09. Replaced the audience scaffolding with live, role-specific workspaces. Added versioned APIs, company membership and application-level document policies. Independently verified admin backend and exercised admin and candidate logins in Chromium with generated fixtures. The rollout checks are still in progress.
- 2026-12-09. Browser login, role redirect and workspace navigation passed on generated fixtures. Admin users, candidate privacy and employer pipeline rendered after login. Mobile candidate navigation fit a 390 px viewport. PHPUnit verified isolation for the application résumé, individually granted versions, restricted employer roles and administrative review.
- 2026-12-09. Applied the migrations to the local SQLite database. Row counts before and after were 32 users, 21 companies, 89 vacancies, 4 applications and 3 messages. SQLite integrity and foreign-key checks passed. Moved all 4 legacy resume files to the private disk. The previous public URL returned 403, and the live public jobs API returned 200. The existing database has no administrator account. Provision a real account through the interactive artisan command described in the workspace guide.

## Target model reconciliation

| Owner section | Working behavior | Remaining depth |
| --- | --- | --- |
| 1.1 | Platform counts and trends with dimensions including period, country, city, language, company and category. Real request metrics and queues for technical users. | Historical dates and errors from before instrumentation have limited coverage. |
| 1.2–1.3 | Searchable account and candidate catalogs, email verification, filters, account controls, profile moderation, session management, CSV export and audit. Private contacts require specific permission and justification. | Two-factor enrollment and automatic execution of approved account deletion remain open. |
| 1.4–1.5 | Companies, team details, verification evidence and restrictions, vacancy lifecycle and request-for-correction moderation. Changes are attributable. | Retention controls for verification records are open. Some older vacancy records lack publication and closing dates. |
| 1.6–1.7 | Managed references, active options, stable native IDs, localized labels, language settings and versioned translations. Locales are activated and versioned through the same language manager. | Full use of all managed taxonomies across forms and filters and translation coverage across legacy screens remain open. |
| 1.8–1.9 | Complaint queue, assignment, decision history and case-specific message access. Audit, SQLite/file health, query durations, HTTP errors, security and failed queue jobs. Backup status is read-only and jobs are disabled. | Monitoring covers observed request errors and queue failures. A dedicated ingestion pipeline for raw Laravel application logs is open. |
| 2.1–2.7 | Dashboard, separately editable identity and career records, private evidence and portfolios, work timeline and a separate Work preferences workspace. Activity reflects recorded requests and events. | Recommendations use supplied, comparable evidence. The radius needs an approximate search origin and vacancy coordinates. The employer's advanced search still uses a subset of professional criteria. |
| 2.8–2.11 | Private résumé manager with validated PDF/DOCX, versioning, builder, protected preview, server PDF export, scoped grants, immutable submitted file, typed answers, applications, interviews and privacy requests. | DOCX preview displays document text. Scheduled digest delivery and automatic execution of approved account deletion remain open. |
| 3.1–3.3 | Company profile, public presentation, scoped HR roles, multi-company membership, verification documents, vacancy priority/openings and lifecycle. | Some recruitment notification settings are stored ahead of the scheduled delivery workflow. |
| 3.4–3.6 | Boolean search, professional filters, scoped candidate cards and department comparison through scorecards. Matching exposes evidence and missing criteria. | Full advanced search and saved filter reuse across every dimension remain incomplete. |
| 3.7–3.10 | Custom pipeline stages, attributable transitions, private notes and scorecards, calendars, tasks, team assignment, activity and eligible talent lists with retention dates. | Offers and acceptance are pipeline events. A separate offer and recruitment document editor and external reminders remain open. |
| 3.11 | Company analytics and selectable measures, date/job filters and summary/month/job/source grouping. CSV, XLSX, JSON and PDF exports. | Sources with no tracked invitation are unattributed. Date-filtered conversion lacks dated view events. PDF export transliterates non-Latin text. Arbitrary grouping remains open. |
| 4–6 | Real API boundaries, model policies, allowlisted responses, scoped database access and audience-specific workspaces. | Complete coverage of every product section remains open as recorded above. |

## Interface and README follow-up

The owner added the full README rewrite, a light semantic theme with WCAG 2.2 AA contrast checks, local Inter with checked script coverage, typography and 4 px spacing scales, standardized controls and the complete named UI and form libraries. The follow-up acceptance ledger is the local unlazy scope `jobboard-ui-docs`.

- Verified 32 text pairs at 4.5:1 or above and 8 essential non-text pairs at 3:1 or above. The light theme uses adjusted control borders and text tokens. Status components use labels and supporting icons. Every required Lucide icon resolves through static named imports. The former Heroicons package and imports were removed after migration.
- Verified 40 named UI exports, the central icon component and 30 named form exports. Chromium at 1440 and 390 px rendered all six layouts, verified local Inter variable loading and tested keyboard drawer focus and return. Candidate sections used 44 px inputs and fit a 390 px viewport in the checked cases. Inter coverage includes Latin, Latin Extended, Cyrillic, Greek and Vietnamese.
- Verified 38 README local references and 18 HTTP examples from the app's route list. The manual describes the working routes and records limitations.

## Workflow follow-up

The owner specified detailed vacancy creation and publication, registration and account recovery, and expanded candidate identity, experience, education, certificates, skills, languages and portfolio. The local unlazy scope `jobboard-workflows` records this separate delivery contract.

The owner added a dedicated work preferences editor covering titles, categories, industries, country, region, city, search radius, employment, workplace, contract, schedule, salary, availability, notice, relocation, travel, remote preference and search status. Optional preferences are neutral when absent. Real recommendations use the supplied information.

The owner expanded Resume Manager to include several resumes, languages and professions, a default, titles, copies, version history, preview, download, visibility, deletion, a builder with templates, PDF export and authorized access history. Uploads require genuine PDF or DOCX up to 10 MB, remain private, and retain the exact sent version in each application. The PDF viewer and builder load on demand.

- Laravel and Vue registration checks passed for both audiences, normalized emails, consent, optional company fields, password minimum and maximum, login throttle, reset, signed verification and session revocation. Registration and recovery use the configured mail transport.
- Browser verification exercised JobForm with managed options, two autosaved revisions, reload, seven editor stages, Tiptap preview and a real 422 focusing the rejected field. The application API additionally checks external redirects, optional documents, required cover letters and typed question snapshots.
- Work Preferences passed scoped API tests and a 390 px production-asset browser run with login, saving and hard reload. The underlying data stays private and reuses legacy values where no explicit preference has been recorded.
- The new account, JobForm and career columns were migrated in place. The former public CV paths stayed private, and counts and SQLite checks remained valid.

## Messaging follow-up

The owner requested separate mobile inbox and thread views and a three-column desktop workspace with dialogue search, real unread counts, avatars, dates, history pagination and vacancy or application context. Messages support text up to 10,000 characters, up to five private PDF, DOCX, JPEG, PNG or WebP attachments of up to 10 MB each, upload progress, abort and retry, contact blocking and complaints. Participants are verified on the server. Polling adapts to activity, pauses in hidden tabs and refreshes on return. The local unlazy scope is `jobboard-chat`.

- The additive chat migration preserved one conversation and three messages in the local database. SQLite checks passed and unauthenticated access to the versioned chat returned HTTP 401. The only configured scheduled task continues to prune expired talent entries.
- HTTP tests covered message pagination, unread state, attachments across all five allowed file types, idempotent retry, blocks, reports, isolation between companies, and denial after membership or company access changes. Image validation accepts static WebP and caps decoded images at 24 megapixels.
- Browser verification at 390, 1024 and 1440 px covered mobile inbox and thread, desktop context, loading earlier messages while preserving position, unread clearing, search, protected PNG upload and download, scoped complaints, block/unblock and server-confirmed sending. The mobile bottom navigation keeps four primary destinations visible and exposes additional destinations through More.

## Quality, documentation and completion criteria

The owner added a Vue and Vite Storybook with stories for base and form components. Stories must demonstrate applicable variants, sizes, loading, empty, disabled, errors, long multilingual content, mobile viewports and accessibility. Documentation must cover props, events, slots and reuse rules. The owner specified the project, cabinet, module and design-system guides, a persistent AGENTS.md policy, repository-wide gates and `docs/reports/ultimate-modernization-report.md`.

The test contract covers Unit, Feature, Integration, Architecture, API Contract, Security, Performance, Accessibility, End-to-End and Visual Regression with PHPUnit, Vitest, Vue Test Utils, Playwright and axe-core. Required scenarios span account flows, company and team management, vacancy editing and publishing, search and favorites, career profiles and résumé versions, applications and ATS, scorecards, talent pool, interviews and offers, messaging and attachments, notifications, moderation and verification, exports and privacy. Verify isolation, error and boundary conditions, slow or offline access, keyboard, mobile and long localized content. Existing screenshot baselines require explicit review for changes.

Architecture gates cover Eloquent serialization, Request validation, presentation-only Resources, document authority, localization, inline styles, unused and cyclic code or dependencies, API schemas, N+1 queries, status changes, bounded collections and lazy workspace bundles. The completion contract requires working behavior, measured performance and accurate production and backup policy evidence. Deployment cannot be declared complete from documentation alone. The local scope is `jobboard-quality`.

The owner's latest instruction supersedes earlier interface specifications about regional time settings. Remove explicit time-zone fields, selectors, displayed identifiers and examples from profiles, settings, booking, chat and the component library. Record the permanent rule in AGENTS.md. Keep existing scheduled instants interpretable and display the dates and times the browser renders locally.

## Related Tree geography

2026-12-09. The owner requested a single source-backed Country → Region → City directory, all 50 specified European country/territory codes, a full Lithuanian Address Register import checked against the supplied 103-city list, current administrative mappings for LV, EE, PL and DE, and documented coverage and attribution for every country. Acceptance includes local idempotent seeders, safe dry-run updates, preserved IDs and usage, relational integrity, administration and lazy branches, bounded location APIs, cascading selectors across current forms, multilingual search, server validation, automated tests, in-place database import, and a measured country report. The local acceptance contract and all 19 request sections are tracked in scope `jobboard-geography`. Intake found three existing countries in `reference_entries`; the current branch has no dedicated models or geography tables.

- 2026-12-09. Проверены и применены три миграции географического справочника. Рабочая SQLite содержит 50 стран и территорий, 1 324 региона и 1 026 404 населённых пункта. Исходные ID 18, 19 и 20 сохранены. Количество вакансий, компаний, пользователей, профилей, откликов и сообщений совпало с исходным. SQLite проверки и проверка контрольных городов прошли. Повторный dry-run показал ноль изменений. [Отчёт по каждой стране](../reports/geography-import.md)
- 2026-12-09. Публичный API и административное дерево используют единый каталог. LocationSelector подключён к регистрации, карьерному профилю, компании, вакансии, поискам и предпочтениям. Chromium подтвердил ленивые ветви, навигацию клавиатурой, поиск без диакритики и сохранение сессии после регистрации. В рабочей базе пока нет учётной записи администратора. Для стран с покрытием GeoNames типы и переводные названия зависят от источника. [Руководство](../modules/geography.md) · [Источники и покрытия](../geography-sources.md)
