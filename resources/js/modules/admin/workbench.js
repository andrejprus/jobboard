import * as apiRoutes from '@/generated/apiRoutes';
import { AccountStatus, ApplicationStatus, Cabinet, CandidateAdminStatus,
    CompanyVerificationStatus, JobLifecycle, ReportStatus } from '@/generated/enums';
import { formatDate, formatNumber } from '@/localization/format';

const column = (key, labelKey, sortable = false) => ({ key, labelKey, sortable });

export const catalogIcons = { users: 'profile', candidates: 'resume', companies: 'companies', jobs: 'jobs', moderation: 'security', applications: 'document' };

export const statusGroups = {
    users: 'account_status',
    candidates: 'candidate_admin_status',
    companies: 'company_verification_status',
    verification: 'company_verification_status',
    jobs: 'job_lifecycle',
    applications: 'application_status',
    moderation: 'report_status',
};

export const catalogs = {
    users: {
        list: apiRoutes.audienceAdminUsersIndex, show: apiRoutes.audienceAdminUsersShow, update: apiRoutes.audienceAdminUsersUpdate,
        columns: [column('id', 'admin.ui.id', true), column('name', 'common.ui.name', true), column('email', 'common.ui.email', true), column('role', 'common.ui.role'), column('status', 'common.ui.status', true), column('created_at', 'admin.record.fields.registered', true), column('last_activity_at', 'admin.record.fields.lastActivity')],
        statuses: Object.values(AccountStatus), roles: Object.values(Cabinet), search: true, detail: '/users',
    },
    candidates: {
        list: apiRoutes.audienceAdminCandidatesIndex, show: apiRoutes.audienceAdminCandidatesShow, update: apiRoutes.audienceAdminCandidatesUpdate,
        columns: [column('id', 'admin.ui.id', true), column('name', 'common.ui.candidate', true), column('category', 'candidate.search.profession'), column('status', 'common.ui.status'), column('visibility', 'admin.record.fields.visibility'), column('completion_percent', 'candidate.ui.profile-completeness'), column('resume_count', 'admin.translations.groups.resumes'), column('applications_count', 'navigation.admin.applications'), column('profile_updated_at', 'admin.record.fields.updated')],
        statuses: Object.values(CandidateAdminStatus), search: true, detail: '/candidates',
    },
    companies: {
        list: apiRoutes.audienceAdminCompaniesIndex, show: apiRoutes.audienceAdminCompaniesShow, update: apiRoutes.audienceAdminCompaniesUpdate,
        columns: [column('id', 'admin.ui.id', true), column('name', 'navigation.employer.section.company', true), column('country', 'geography.country'), column('company_status', 'common.ui.status'), column('verification_status', 'navigation.admin.verification'), column('active_jobs_count', 'admin.record.fields.activeJobs'), column('applications_count', 'navigation.admin.applications'), column('reports_count', 'admin.record.fields.complaints')],
        statuses: Object.values(CompanyVerificationStatus), search: true, detail: '/companies',
    },
    verification: { detail: '/companies', preset: CompanyVerificationStatus.Pending },
    jobs: {
        list: apiRoutes.audienceAdminJobsIndex, show: apiRoutes.audienceAdminJobsShow, update: apiRoutes.audienceAdminJobsUpdate,
        columns: [column('id', 'admin.ui.id', true), column('title', 'common.ui.vacancy', true), column('company', 'navigation.employer.section.company'), column('location', 'common.ui.location'), column('status', 'common.ui.status', true), column('moderation_status', 'navigation.admin.moderation'), column('applications_count', 'navigation.admin.applications'), column('views_count', 'admin.record.fields.views')],
        statuses: Object.values(JobLifecycle), search: true, detail: '/jobs',
    },
    applications: {
        list: apiRoutes.audienceAdminApplicationsIndex, show: apiRoutes.audienceAdminApplicationsShow,
        columns: [column('id', 'admin.ui.id'), column('job', 'common.ui.vacancy'), column('company', 'navigation.employer.section.company'), column('candidate_id', 'admin.record.fields.candidateID'), column('status', 'common.ui.status'), column('created_at', 'admin.record.fields.submitted')],
        statuses: Object.values(ApplicationStatus).filter((status) => status !== ApplicationStatus.Sent), detail: '/applications',
    },
    moderation: {
        list: apiRoutes.audienceAdminModerationIndex, show: apiRoutes.audienceAdminModerationShow, update: apiRoutes.audienceAdminModerationUpdate,
        columns: [column('id', 'admin.ui.id'), column('target_type', 'admin.record.fields.target'), column('reason', 'common.ui.reason'), column('priority', 'common.ui.priority'), column('status', 'common.ui.status'), column('assignee_id', 'admin.ui.assignee-id'), column('created_at', 'admin.record.fields.filed')],
        statuses: Object.values(ReportStatus), preset: ReportStatus.Open, detail: '/moderation',
    },
    'audit-log': {
        list: apiRoutes.audienceAdminAuditLogIndex,
        columns: [column('id', 'admin.ui.id'), column('action', 'common.ui.action'), column('actor_id', 'admin.record.fields.actorID'), column('subject_type', 'admin.record.fields.subject'), column('subject_id', 'admin.record.fields.subjectID'), column('created_at', 'admin.ui.time')],
        search: true,
    },
};

export const recordFields = {
    id: 'admin.ui.id', first_name: 'common.firstName', last_name: 'common.lastName', locale: 'candidate.settings.language', country: 'geography.country', email: 'common.ui.email',
    name: 'common.ui.name', status: 'common.ui.status', created_at: 'admin.record.fields.created', last_activity_at: 'admin.record.fields.lastActivity', email_verified: 'auth.emailVerified',
    two_factor_enabled: 'admin.record.fields.twoFactorEnabled', role: 'common.ui.role', admin_level: 'admin.ui.administrator-level', reports_count: 'admin.record.fields.complaints',
    administrative_actions_count: 'admin.record.fields.administrativeActions', jobs_count: 'admin.record.fields.vacancies', applications_count: 'navigation.admin.applications',
    category: 'admin.record.fields.professionCategory', visibility: 'admin.record.fields.profileVisibility', completion_percent: 'candidate.ui.profile-completeness', resume_count: 'admin.translations.groups.resumes', profile_updated_at: 'admin.record.fields.profileUpdated',
    website: 'company.editor.field.website', legal_name: 'company.editor.field.legal_name', registration_number: 'company.editor.field.registration_number', legal_address: 'company.editor.field.legal_address',
    company_status: 'common.ui.status', industry: 'company.editor.field.industry', size: 'company.editor.field.size', owner_name: 'admin.record.fields.owner', verification_status: 'navigation.admin.verification',
    verification_note: 'admin.record.fields.verificationNote', verified_at: 'admin.record.fields.verifiedAt', publishing_restricted: 'admin.record.fields.publishingRestricted',
    active_jobs_count: 'admin.record.fields.activeJobs', hires_count: 'admin.record.fields.hires', title: 'common.ui.title', company: 'navigation.employer.section.company', employment_type: 'candidate.profile.employmentType',
    location: 'common.ui.location', city: 'geography.city', salary_range: 'admin.record.fields.salary', currency: 'common.ui.currency', published_at: 'common.ui.published', expires_at: 'admin.record.fields.expires',
    moderation_status: 'admin.record.fields.moderationStatus', moderation_note: 'admin.record.fields.moderationNote', views_count: 'admin.record.fields.views', job: 'common.ui.vacancy',
    candidate_id: 'admin.record.fields.candidateID', has_resume: 'admin.record.fields.resumeAttached', target_type: 'admin.record.fields.targetType', target_id: 'admin.record.fields.targetID',
    reporter_id: 'admin.record.fields.reporterID', reason: 'common.ui.reason', details: 'common.ui.details', priority: 'common.ui.priority', assignee_id: 'admin.ui.assignee-id',
    resolved_at: 'admin.record.fields.resolved', resolution_note: 'admin.record.fields.decision', description: 'editor.referenceDescription',
    updated_at: 'admin.record.fields.updated', withdrawn_at: 'enums.application_status.withdrawn.label',
};

const cabinetLabels = {
    [Cabinet.Candidate]: 'common.ui.candidate',
    [Cabinet.Employer]: 'common.ui.employer',
    [Cabinet.Admin]: 'admin.ui.administrator',
};

const fieldEnumGroups = {
    role: 'cabinet',
    admin_level: 'admin_level',
    moderation_status: 'moderation_status',
    verification_status: 'company_verification_status',
    company_status: 'company_status',
    visibility: 'profile_audience',
    target_type: 'report_target',
    priority: 'report_priority',
    reason: 'report_reason',
    size: 'company_size',
};

export function readableValue(key, value, language, enumGroup = fieldEnumGroups[key]) {
    if (value === undefined || value === null || value === '') return '—';
    if (key === 'completion_percent') return formatNumber(Number(value) / 100, { style: 'percent' }, language.current);
    if (typeof value === 'boolean') return language.text(value ? 'jobs.ui.yes' : 'jobs.ui.no');
    if ((key.endsWith('_at') || key === 'hour') && Number.isFinite(Date.parse(value))) {
        return formatDate(value, { dateStyle: 'medium', timeStyle: 'short' }, language.current);
    }
    const label = enumGroup && /^[a-z0-9_-]+$/u.test(value)
        && language.text(`enums.${enumGroup}.${String(value).replaceAll('-', '_')}.label`);
    if (label) return label;
    if (enumGroup === 'cabinet' && Object.hasOwn(cabinetLabels, value)) {
        const fallback = language.text(cabinetLabels[value]);
        if (fallback) return fallback;
    }
    if (['role', 'admin_level', 'status', 'visibility', 'moderation_status', 'company_status', 'verification_status', 'target_type', 'reason', 'priority'].includes(key)) {
        return String(value).replaceAll('_', ' ').replace(/^./, (c) => c.toUpperCase());
    }

    return value;
}
