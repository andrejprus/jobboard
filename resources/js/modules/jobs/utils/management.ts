export const jobLifecycleStates = ['active', 'draft', 'paused', 'closed', 'archived', 'expired'] as const;
export const jobPriorities = ['low', 'normal', 'high', 'urgent'] as const;
export const jobManagementSorts = ['published_at', 'expires_at', 'title', 'views_count', 'applications_count', 'priority'] as const;

export const jobActionLabels = {
    preview: 'employer.ui.vacancy-preview',
    edit: 'common.ui.edit-vacancy',
    copy: 'resumes.ui.copy',
    publish: 'jobForm.ui.publish-vacancy',
    pause: 'jobs.lifecycle.pause',
    extend: 'jobs.lifecycle.extend',
    close: 'common.ui.close',
    archive: 'jobs.lifecycle.archive',
    applications: 'navigation.admin.applications',
    statistics: 'navigation.employer.analytics',
    assign: 'employer.ui.assign-recruiter',
} as const;

export const jobBulkActions = ['pause', 'extend', 'close', 'archive'] as const;
