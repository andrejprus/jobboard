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
| 1.2–1.3 | Searchable account and candidate catalogs, filters, account controls, profile moderation, session management, CSV export and audit. Private contacts require specific permission and justification. | Two-factor enrollment and verification status are absent. Account deletion requests can be reviewed and approved, with execution left open. |
| 1.4–1.5 | Companies, team details, verification evidence and restrictions, vacancy lifecycle and request-for-correction moderation. Changes are attributable. | Retention controls for verification records are open. Some older vacancy records lack publication and closing dates. |
| 1.6–1.7 | Managed references, active options, stable native IDs, localized labels, language settings and versioned translations. Locales are activated and versioned through the same language manager. | Full use of all managed taxonomies across forms and filters and translation coverage across legacy screens remain open. |
| 1.8–1.9 | Complaint queue, assignment, decision history and case-specific message access. Audit, SQLite/file health, query durations, HTTP errors, security and failed queue jobs. Backup status is read-only and jobs are disabled. | Monitoring covers observed request errors and queue failures. A dedicated ingestion pipeline for raw Laravel application logs is open. |
| 2.1–2.7 | Dashboard, professional profile and work timeline, education, certificates, skills, language levels, interests and job preferences. Activity reflects recorded requests and events. | Recommendations use the implemented professional signals. The full preference set is stored and several dimensions are still unused in recommendation ranking. |
| 2.8–2.11 | Private résumé manager, versioning, builder, preview, scoped grants, immutable submitted version, screening answers, applications, interviews and privacy requests. | Résumés use browser Save as PDF. Job suggestions from saved searches appear in the cabinet. Scheduled digest delivery and execution of approved account deletion are open. |
| 3.1–3.3 | Company profile, public presentation, scoped HR roles, multi-company membership, verification documents, vacancy priority/openings and lifecycle. | Some recruitment notification settings are stored ahead of the scheduled delivery workflow. |
| 3.4–3.6 | Boolean search, professional filters, scoped candidate cards and department comparison through scorecards. Matching exposes evidence and missing criteria. | Full advanced search and saved filter reuse across every dimension remain incomplete. |
| 3.7–3.10 | Custom pipeline stages, attributable transitions, private notes and scorecards, calendars, tasks, team assignment, activity and eligible talent lists with retention dates. | Offers and acceptance are pipeline events. A separate offer and recruitment document editor and external reminders remain open. |
| 3.11 | Company analytics and selectable measures, date/job filters and summary/month/job/source grouping. CSV, XLSX, JSON and PDF exports. | Sources with no tracked invitation are unattributed. Date-filtered conversion lacks dated view events. PDF export transliterates non-Latin text. Arbitrary grouping remains open. |
| 4–6 | Real API boundaries, model policies, allowlisted responses, scoped database access and audience-specific workspaces. | Complete coverage of every product section remains open as recorded above. |

## Interface and README follow-up

The owner added the full README rewrite, a light semantic theme with WCAG 2.2 AA contrast checks, local Inter with checked script coverage, typography and 4 px spacing scales, standardized controls and the complete named UI and form libraries. The follow-up acceptance ledger is the local unlazy scope `jobboard-ui-docs`.

## Workflow follow-up

The owner specified detailed vacancy creation and publication, registration and account recovery, and expanded candidate identity, experience, education, certificates, skills, languages and portfolio. The local unlazy scope `jobboard-workflows` records this separate delivery contract.

The owner added a dedicated work preferences editor covering titles, categories, industries, country, region, city, search radius, employment, workplace, contract, schedule, salary, availability, notice, relocation, travel, remote preference and search status. Optional preferences are neutral when absent. Real recommendations use the supplied information.

The owner expanded Resume Manager to include several resumes, languages and professions, a default, titles, copies, version history, preview, download, visibility, deletion, a builder with templates, PDF export and authorized access history. Uploads require genuine PDF or DOCX up to 10 MB, remain private, and retain the exact sent version in each application. The PDF viewer and builder load on demand.
