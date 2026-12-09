# JobBoard workspaces

JobBoard has three signed-in workspaces and a public site. Each workspace has its own Vue layout and route module. Laravel selects the workspace from the authenticated account and checks record access before building the response.

| Workspace | UI | API | Main work |
| --- | --- | --- | --- |
| Public site | `/`, `/jobs`, `/companies/:slug` | `/api/v1/public` | Browse open jobs and company profiles, read published content and retrieve managed reference data |
| Administration | `/admin` | `/api/v1/admin` | Platform dashboard, catalogs, verification, moderation, references, translations, content, monitoring and audit |
| Career | `/candidate` | `/api/v1/candidate` | Profile, timeline, work preferences, résumés, search, applications, interviews, messages and privacy |
| Recruitment | `/employer` | `/api/v1/employer` | Company and team, vacancies, recruitment pipeline, interviews, tasks, scorecards, talent pool and reports |

## Access and files

- The stored candidate role remains `seeker`. Administrators have explicit levels and abilities. Management of company records follows the active company, membership role, individual permissions and job assignments. A company owner can authorize staff from several companies independently.
- Candidate search evaluates the privacy setting, company verification, prior applications, blocked companies and platform moderation before returning results. Public candidate profiles require explicit public visibility. Contact fields have separate consent controls.
- Application documents use the private local disk. The candidate owns the source résumé. Each submitted application retains its selected version, and a candidate can also grant a company a version-specific download. A company grant is revocable. Company staff need the relevant job or candidate permission. Administrative application downloads require `admin.pii`, a justification and an audit record. Message review requires the relevant complaint and `admin.messages.review`.
- Legacy job, application, chat and lookup endpoints remain available for established clients. Private fields previously exposed by legacy JSON, static resume URLs or email are now filtered using the same access rules. Scope-linked emails open the corresponding hiring record.
- Account operations use `/api/v1/account`. Separate registration forms open at `/register/candidate` and `/register/employer`. Password recovery and email verification use expiring links. Own session controls are available at `/account/sessions`.
- Employers create and edit vacancies through the revisioned JobForm draft routes. Published descriptions use a restricted Tiptap document. The application stores an immutable attachment or selected résumé version and a snapshot of the submitted screening answers.
- Candidate work preferences are independent of public and employer profile data. The recommendations query compares available job evidence with supplied preferences. Geolocation and optional data stay private and are excluded from employer payloads unless explicitly represented in an allowed professional field.
- Applicants and employers open their own messages route. Chat history and attachments are authorized for the exact participant and associated company. Blocking prevents two-way sending and leaves the history accessible. Message reports use a conversation-scoped endpoint and go to the administration queue.

## Data behind the dashboards

Administration aggregates users, companies, vacancy states, applications, recorded hires, reports and requests. Employer analytics use company-scoped vacancies, transition timestamps and interviews. Career activity counts successful authorized profile and document requests, employer invitations, unread incoming messages and the candidate's own records. A metric without the needed historical events has incomplete coverage. Hiring-source reports group applications with no recorded provenance as unattributed.

Candidate matching exposes its individual criteria and measured coverage. Listed skill overlap determines order. The score averages observable configured criteria, including skills, experience, location, language, work format, education and salary when the vacancy specifies them. Salary comparisons require matching currency and period. Missing evidence is shown as requiring review. A recruiter controls the hiring stage.

Admins can publish managed translations as JSON versions. Supported locales drive API language selection and shared navigation strings. Native profession categories, employment types and skills keep their existing IDs. Managed entries control active choices in the core vacancy forms. Reference endpoints also expose the additional taxonomies for profile and recruitment options.

## Local rollout

Use the project's PHP 8.6 runtime. Run `php artisan migrate`, then `php artisan resumes:privatize` in the current workspace. The résumé command moves legacy uploads from the public disk into private storage and can be repeated after interruption. It reports missing files and never uses an unauthenticated download fallback.

Provision an administrator with `php artisan admin:create EMAIL`. The command prompts for a password and records the change. The development seeder creates demonstration accounts only when seeding local or testing databases. Backup jobs are disabled. The Backup page reports that policy. The Laravel scheduler can remove talent-pool entries at their recorded retention deadlines.

## Verification

Run the PHP test suite from the PHP 8.6 project environment, followed by `npm test` and `npm run build`. The local acceptance ledger is `.unlazy/jobboard-cabinets/GATES.md`. The [task register](register.md) records verification and remaining target-model gaps.
