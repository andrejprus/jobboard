# JobBoard: target functional model of the three interfaces

Source: the owner's specification of 2026-12-09, kept here so every agent and session reads one text. The owner's own words: this is the **target** functional model, not a claim that the listed modules already exist in the repository. Wording is the owner's (transliterated Russian); section numbers are the owner's.

Core principle: **the administrator manages the platform, the job seeker manages their career, the company manages the hiring process.** Three principally different working tools, NOT one dashboard with buttons hidden by role. All three share one Design System, common components, localization and one business architecture, but have different API Resources, Policies, navigation, statistics and access rights.

The owner's later instruction applies to every interface, including booking, profiles, settings, chat, shared components and their examples. Users enter dates and times, and the browser converts them to scheduled instants and renders stored instants as local dates and times. User-facing time zone fields, selectors, labels, suffixes, identifiers and examples are prohibited. [Permanent project rules](../../AGENTS.md)

## 1. Administrator of the platform

Admin sees the whole platform and controls data quality, security, moderation, users, companies and the technical state of the system.

### 1.1 Main page (dashboard)
Show: total users; seekers; employers; registered companies; active and blocked users; new registrations today / week / month / year; active, closed, expired and archived vacancies; number of uploaded resumes; number of applications; number of successful hires confirmed in the system; average time to close a vacancy; most popular professions; most demanded professional skills; statistics by country, city and language; companies awaiting verification; complaints awaiting review; technical errors; API usage statistics; state of the database and of the file storage. ALL statistics need filters by period, country, category, company and other relevant parameters.

### 1.2 User management
One catalog of users with search, filters, sorting, pagination.
- Main info: ID, first name, last name, email, account status, roles, language, country, registration date, last activity, email-verification status, presence of two-factor authentication.
- Additional: history of account changes, active sessions, linked companies, counts of vacancies, applications, complaints and administrative actions.
- Actions: block, unblock, role management, end sessions, send a system notification, review an account-deletion request, export data within the admin's authority.
- The admin must NEVER see passwords, secret authentication keys or full access tokens.

### 1.3 Job-seeker management
Admin sees profile status, completeness percent, professional category, visibility status, number of resumes, applications and complaints, date of last update. Admin can moderate public profiles, review complaints, hide prohibited content, block suspicious accounts. Access to closed resumes, contacts and other personal data needs separate administrative rights and is registered in the audit log.

### 1.4 Company management
Per company: legal name, registration number, country, address, industry, company size, website, verification status, account owner, members of the HR team. Also: counts of active vacancies, applications, hired employees, complaints; change history; documents required for verification. Admin can confirm a company, reject verification with a reason, request additional documents, restrict publishing of vacancies, block violators.

### 1.5 Vacancy management
All vacancies of the system regardless of status. Show: title, company, category, country, city, employment type, salary, currency, publication date, expiry date, views, applications, complaints, current moderation status. Per vacancy a change history (who, when, which field changed). Admin can approve publication, reject, request corrections, temporarily hide or archive.

### 1.6 Reference data (one of the most important sections)
All forms and filters of the platform must use centralized reference data, never hardcoded values. Admin manages: profession categories, subcategories, positions, skills, industries, countries, regions, cities, currencies, languages, language proficiency levels, education levels, employment types, work formats, contract types, social benefits, application statuses, rejection reasons. Each record: stable identifier, localized name, description, sort order, active flag, optionally a parent category.

### 1.7 Language manager
Full Language Manager: activate/deactivate languages, set the default language, manage translatable reference data and content, check missing translations, see fill percent per language. System translations from language files are managed through a CONTROLLED mechanism with version history, import and export; the web panel must never freely edit executable PHP files.

### 1.8 Moderation and security (Moderation Center)
Collects complaints about vacancies, companies, candidates, spam, fraud, scams, discriminatory requirements, inadmissible content. Each complaint: category, description, source, priority, status, responsible moderator, review history, final decision. Private messages must NOT be freely available to all admins: access to specific messages while reviewing a complaint must be justified, limited by rights and registered.

### 1.9 Technical information
An admin with technical rights sees: SQLite state, database size, document-storage size, number of API requests, average response time, slow SQL queries, application errors, failed queue jobs, application / PHP / Laravel versions, state of backups, results of system checks. Add: Audit Log, Activity Log, Error Log, API Monitoring, System Health, Backup Management, Security Center.

## 2. Job seeker ("Moj kabinet")
Oriented to job search, a professional profile, resume management, applications, communication with employers and control of the hiring process.

### 2.1 Main page
Profile completeness percent; recommended vacancies; latest applications; interview invitations; unread messages; favorite vacancies; new vacancies for saved filters; resume-improvement tips. Also: how many employers viewed the profile, how many times the resume was downloaded by authorized employers, how many companies invited the candidate to apply. These statistics must rest ONLY on really registered events.

### 2.2 Personal information
Basic: first name, last name, avatar, professional headline, short about, country, city, email, phone, preferred language. Professional links: personal site, portfolio, GitHub, GitLab, LinkedIn, Behance, Dribbble, others. Every contact datum has its own visibility setting; the seeker decides what employers can see. Do NOT require age, gender, marital status, nationality, religion, health or other data not needed for professional matching.

### 2.3 Professional profile
Specialization, main profession, additional professions, qualification level, total experience, specialized skills, technologies, industries, achievements, recommendations. Per skill: proficiency level, years of experience, date last used, ability to confirm with a certificate or portfolio.

### 2.4 Work history
Unlimited number of jobs (within reasonable technical limits). Each: company name, position, employment type, country, city, start and end, current-job flag, duties, achievements, technologies, skills. Shown as a Timeline component.

### 2.5 Education and certificates
Education: institution, speciality, education level, period, country, city, description, qualification obtained. Certificates: name, organization, issue date, expiry date, certificate id, verification URL, optional attached document.

### 2.6 Languages
Per language: A1, A2, B1, B2, C1, C2 or native. Optionally separately speaking, writing, reading, listening. Optional language-certificate flag.

### 2.7 Job preferences (own section, used by the automatic matching)
Desired positions, profession categories, preferred industries, countries, cities, search radius, employment types, work format, work schedule, minimum and desired salary, currency, salary period, readiness for business trips, readiness to relocate, possible start date. Optional wherever absence does not hurt the core features.

### 2.8 Resumes (full Resume Manager)
Upload several resumes; different resumes for different professions and languages; choose the main one; resume builder; several templates; PDF export; preview; version history; copy, edit, delete. Per resume: title, language, format, file size, created, updated, visibility status, history of permitted views. An employer who received an application sees the exact resume VERSION the candidate sent.

### 2.9 Application history
Statuses: 1 application sent (employer received documents); 2 viewed (employer opened it); 3 under review; 4 interview; 5 job offer; 6 hired. Alternative states: rejection, withdrawal, vacancy closed. Per application show: vacancy, company, date, current status, sent resume, cover letter, answers to questions, history of PUBLIC status changes, messages, scheduled interviews. Seeker can withdraw an application but must NOT see internal notes and confidential HR assessments.

### 2.10 Interviews
The interview calendar shows the company, vacancy, local date and time, format, address or video link, contact person and preparation instructions. A job seeker can confirm, decline or propose another date and time.

### 2.11 Privacy
Seeker manages availability of data, resumes, phones, email, work history and the professional profile. Profile modes: public; verified employers only; only companies the seeker applied to; fully closed. Also: hide the profile from specific companies (including the current employer), switch off recommendations, request export or deletion of personal data.

## 3. Company that looks for employees (Employer cabinet = full ATS and Recruitment Management System)

### 3.1 Company information
Commercial name, legal name, registration number, VAT number, country of registration, legal address, actual address, founding year, industry, company size, number of employees, phone, email, site, social networks. Public profile: logo, cover, office photos, description, history, mission, corporate culture, working conditions, social benefits, development opportunities, hiring-process info. Also show all active vacancies and the verification status.

### 3.2 HR team management
Do NOT bind one company to one user. One company has several employees working with vacancies and candidates at once. Roles: Company Owner (full control of settings and team); Company Administrator (company, users and rights); HR Manager (hiring process and candidates); Recruiter (candidate search and assigned vacancies); Hiring Manager (evaluate candidates and decide within own vacancies); Interviewer (conduct interviews, fill assessments); Viewer (view permitted information only). Per member store: position, role, individual permissions, activity status, join date, assigned vacancies, responsible candidates, action history. One recruiter can work with several companies if they have the permissions.

### 3.3 Vacancy management
Employer sees all own vacancies, statuses, publication dates, views, saves, applications, interviews, offers, hires. Also: responsible recruiter, vacancy priority, number of needed employees, already hired, remaining open places, change history. Per vacancy: edit, copy, preview, publish, pause, extend, close, archive.

### 3.4 Candidate search
Simple search, advanced search, Boolean Search, filters, saved searches, candidate lists, recommendations, candidate comparison. Search by profession, specialization, skills, years of experience, qualification level, education, certificates, languages, location, desired work format, salary expectations, availability, readiness to relocate. NO filters on irrelevant personal characteristics that could lead to discriminatory selection.

### 3.5 Candidate card
Everything the candidate permits: professional profile, work history, education, certificates, skills, languages, portfolio, resumes, preferences, salary expectations. Plus the interaction history of this candidate with THIS company: previous applications, interviews, invitations, messages. (Example card: initials, headline, location, availability, years of experience, salary expectation, work format, level, notice period, skills, languages with levels, "CV available according to candidate's settings".)

### 3.6 Automatic candidate matching
For each vacancy find matching candidates and explain the reasons. Example score breakdown: skills, experience, languages, salary expectations, location, work format, education; "8 of 9 required skills; one skill needs additional verification". The percent must be understandable, computed from DOCUMENTED criteria, and must not automatically decide the candidate's fate. Missing information is NOT absence of qualification. The final decision is made by a responsible person.

### 3.7 ATS: hiring process
Kanban Board: move candidates between hiring stages, assign responsible employees, add tasks, schedule interviews. Default stages example: New, Review, Shortlist, Interview, Offer, Hired. Per candidate in the process: current stage, responsible recruiter, stage-transition date, status history, internal notes, interview assessments, tasks, reminders, documents, job offers, reason for ending the process. Every company can configure its OWN stages without changing the source code.

### 3.8 Candidate evaluation (Scorecard System)
Several HR specialists independently evaluate skills, technical knowledge, relevant experience, problem solving, communication, fit to the vacancy requirements. Each assessment: criterion, score, comment, author, creation date. Different scorecard templates per profession; compare candidates by the same criteria.

### 3.9 Calendar and tasks
Common interview calendar, individual recruiter calendars, task list, reminders about candidates who need an answer, event history, schedule-conflict information. Task: title, description, priority, assignee, linked vacancy, linked candidate, due date, status.

### 3.10 Candidate base (Talent Pool)
Internal lists (Laravel Developers, Project Managers, Designers, Future Candidates, Candidates for Next Year), tags, professional categories, notes, reminders, interaction history. Storage must respect privacy settings, the legal basis of processing and data retention periods.

### 3.11 Analytics and reports
Effectiveness of vacancies and of application sources (search, recommendations, invitations, external links), recruiter activity, views, applications, interviews, rejections, offers, successful hires. Metrics: Time to Hire, Time to Fill, Application Conversion Rate, Interview Conversion Rate, Offer Acceptance Rate, average response time to a candidate. Report builder: choose metrics, filters, periods, grouping; export to CSV, Excel, JSON, PDF.

## 4. Separation of access to information
Implemented NOT only in the Vue UI but also in Laravel Policies, API Resources, Requests and database queries.

| Information | Admin | Seeker | Company |
|---|---|---|---|
| Public vacancies | full | full | full (guests too) |
| Closed candidate CV | only with a special permission (audited) | owner | only through access the candidate granted |
| Internal HR assessments | none | none | only authorized employees of that company |
| Recruiter notes | none (unless a justified, audited access) | none | authorized employees of that company |
| Platform-wide statistics | full | none | none |
| Technical logs | technical administrators only | none | none |
| Company statistics | authorized administration | none | own company only |
| Application history of a seeker | limited | own | only applications related to that company |

## 5. Navigation (target)
- **Admin**: Dashboard, Polzovateli, Soiskateli, Kompanii, Vakansii, Otkliki, Moderacija, Verifikacija, Spravocniki, Perevody, Kontent, Analitika, Monitoring, Audit Log, Backup, Nastroyki.
- **Seeker**: Dashboard, Poisk raboty, Rekomendacii, Moj profil, Moi CV, Moi otkliki, Izbrannoe, Moi poiski, Sobesedovanija, Soobsenija, Uvedomlenija, Statistika, Privatnost, Nastroyki.
- **Company**: Dashboard, Kompanija, Vakansii, Poisk kandidatov, Kandidaty, ATS Pipeline, Talent Pool, Kalendar, Zadaci, Soobsenija, Uvedomlenija, Komanda, Analitika, Otcety, Nastroyki.

## 6. Architecture (owner's recommendation)
Separate functional modules per area; do not duplicate shared components, models and business logic.
```
resources/js/
  layouts/       AdminLayout.vue  CandidateLayout.vue  EmployerLayout.vue  PublicLayout.vue
  modules/       admin/ candidate/ employer/ jobs/ companies/ resumes/ applications/ recruitment/
                 interviews/ talent-pool/ messaging/ notifications/ analytics/ reports/ settings/
  components/    ui/ forms/ charts/ tables/ navigation/ feedback/
```
Backend API split by audience: `/api/v1/public/`, `/api/v1/candidate/`, `/api/v1/employer/`, `/api/v1/admin/`.
One model, several API Resources: `CandidatePublicResource`, `CandidateEmployerResource`, `CandidatePrivateResource`, `CandidateAdminResource`; `JobPublicResource`, `JobEmployerResource`, `JobAdminResource`; `CompanyPublicResource`, `CompanyPrivateResource`, `CompanyAdminResource`. Return only what the caller may receive, instead of sending the whole model to the frontend and hoping Vue hides fields.

---

# Implementation decisions (main thread, 2026-12-09)

- **Naming.** The audience/cabinet key is `candidate` (URLs, layouts, modules, API prefix, `cabinet` field of `/api/user`); the stored `users.role` value stays `seeker` (existing data, API and tests) and `User::cabinet()` maps seeker -> `candidate`. Employer = `employer`, admin = `admin`. The UI says "soiskatel", "rabotodatel/kompanija", "administrator".
- **Admin identity** is the boolean `users.is_admin` (never mass assignable), not a widened role CHECK (users is the FK parent of seven cascading tables).
- **Company membership is a foundation concern.** Employer authorization must be built on `company_members` (company, user, company role, permissions), not on `companies.user_id`, from the start, because section 3.2 forbids binding a company to one user.
- **Honest status of the dashboard metrics**: the current schema cannot yet compute expired/archived vacancies, time-to-close, country/city/language splits, confirmed hires, company verification queue, API usage and technical errors; the foundation steps add the columns/tables and capture. A "resume" today is only the file attached to an application until the Resume Manager exists. Two-factor authentication does not exist in the app; the catalog shows a flag column that stays false until 2FA is built.
- **Phases.** P0 foundation (identity, audiences, layouts, guards, schema, company membership). P1 platform core: admin dashboard 1.1 and user management 1.2, candidate and employer cabinets on existing features, notifications, deletion/export requests, per-audience Resources and Policies, access-matrix tests. P2 admin back office: companies/verification, vacancies moderation, complaints, reference data, language manager, technical center, audit. P3 candidate depth (2.2 to 2.11). P4 employer depth (3.1 to 3.11: team, ATS, scorecards, calendar, talent pool, reports).

## Implementation record

The [workspace guide](overview.md) describes the deployed behavior. The [task register](register.md) records verification and remaining differences from this target.
