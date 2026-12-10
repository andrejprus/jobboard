import { AccountStatus, Cabinet, CandidateAdminStatus,
    CompanyVerificationStatus, JobLifecycle, ReportStatus } from '@/generated/enums';

const column = (key, label, sortable = false) => ({ key, label, sortable });

export const catalogs = {
    users: {
        columns: [column('id', 'ID', true), column('name', 'Name', true), column('email', 'Email', true), column('role', 'Role'), column('status', 'Status', true), column('created_at', 'Registered', true), column('last_activity_at', 'Last activity')],
        statuses: Object.values(AccountStatus), roles: Object.values(Cabinet), search: true, detail: '/users',
    },
    candidates: {
        columns: [column('id', 'ID', true), column('name', 'Candidate', true), column('category', 'Profession'), column('status', 'Status'), column('visibility', 'Visibility'), column('completion_percent', 'Completeness'), column('resume_count', 'Resumes'), column('applications_count', 'Applications'), column('profile_updated_at', 'Updated')],
        statuses: Object.values(CandidateAdminStatus), search: true, detail: '/candidates',
    },
    companies: {
        columns: [column('id', 'ID', true), column('name', 'Company', true), column('country', 'Country'), column('verification_status', 'Verification'), column('active_jobs_count', 'Active jobs'), column('applications_count', 'Applications'), column('reports_count', 'Complaints')],
        statuses: Object.values(CompanyVerificationStatus), search: true, detail: '/companies',
    },
    verification: { detail: '/companies', preset: CompanyVerificationStatus.Pending },
    jobs: {
        columns: [column('id', 'ID', true), column('title', 'Job', true), column('company', 'Company'), column('location', 'Location'), column('status', 'Status', true), column('moderation_status', 'Moderation'), column('applications_count', 'Applications'), column('views_count', 'Views')],
        statuses: Object.values(JobLifecycle), search: true, detail: '/jobs',
    },
    applications: {
        columns: [column('id', 'ID'), column('job', 'Job'), column('company', 'Company'), column('candidate_id', 'Candidate ID'), column('status', 'Status'), column('created_at', 'Submitted')],
        detail: '/applications',
    },
    moderation: {
        columns: [column('id', 'ID'), column('target_type', 'Target'), column('reason', 'Reason'), column('priority', 'Priority'), column('status', 'Status'), column('assignee_id', 'Assignee ID'), column('created_at', 'Filed')],
        statuses: Object.values(ReportStatus), preset: ReportStatus.Open, detail: '/moderation',
    },
    'audit-log': {
        columns: [column('id', 'ID'), column('action', 'Action'), column('actor_id', 'Actor ID'), column('subject_type', 'Subject'), column('subject_id', 'Subject ID'), column('created_at', 'Time')],
        search: true,
    },
};

export const longFields = {
    id: 'ID', first_name: 'First name', last_name: 'Last name', locale: 'Language', country: 'Country', email: 'Email',
    name: 'Name', status: 'Status', created_at: 'Created', last_activity_at: 'Last activity', email_verified: 'Email verified',
    two_factor_enabled: 'Two-factor enabled', role: 'Role', admin_level: 'Administrator level', reports_count: 'Complaints',
    administrative_actions_count: 'Administrative actions', jobs_count: 'Vacancies', applications_count: 'Applications',
    category: 'Profession category', visibility: 'Profile visibility', completion_percent: 'Profile completeness', resume_count: 'Resumes', profile_updated_at: 'Profile updated',
    website: 'Website', legal_name: 'Legal name', registration_number: 'Registration number', legal_address: 'Legal address',
    industry: 'Industry', size: 'Company size', owner_name: 'Owner', verification_status: 'Verification',
    verification_note: 'Verification note', verified_at: 'Verified at', publishing_restricted: 'Publishing restricted',
    active_jobs_count: 'Active jobs', hires_count: 'Hires', title: 'Title', company: 'Company', employment_type: 'Employment type',
    location: 'Location', city: 'City', salary_range: 'Salary', currency: 'Currency', published_at: 'Published', expires_at: 'Expires',
    moderation_status: 'Moderation status', moderation_note: 'Moderation note', views_count: 'Views', job: 'Job',
    candidate_id: 'Candidate ID', has_resume: 'Resume attached', target_type: 'Target type', target_id: 'Target ID',
    reporter_id: 'Reporter ID', reason: 'Reason', details: 'Details', priority: 'Priority', assignee_id: 'Assignee ID',
    resolved_at: 'Resolved', resolution_note: 'Decision', description: 'Description',
};

export function readableValue(key, value, locale) {
    if (value === undefined || value === null || value === '') return '—';
    if (key === 'completion_percent') return `${value}%`;
    if (typeof value === 'boolean') return value ? 'Yes' : 'No';
    if ((key.endsWith('_at') || key === 'hour') && Number.isFinite(Date.parse(value))) {
        return new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value));
    }
    if (['role', 'admin_level', 'status', 'visibility', 'moderation_status', 'verification_status', 'target_type', 'reason', 'priority'].includes(key)) {
        return String(value).replaceAll('_', ' ').replace(/^./, (c) => c.toUpperCase());
    }

    return value;
}
