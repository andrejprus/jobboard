import { JobCommand, JobLifecycle, JobManagementSort, JobPriority } from '@/generated/enums';

export const jobLifecycleStates = Object.values(JobLifecycle);
export const jobPriorities = Object.values(JobPriority);
export const jobManagementSorts = Object.values(JobManagementSort);

export const jobActionLabels = {
    preview: 'employer.ui.vacancy-preview',
    edit: 'common.ui.edit-vacancy',
    [JobCommand.Copy]: 'resumes.ui.copy',
    [JobCommand.Publish]: 'jobForm.ui.publish-vacancy',
    [JobCommand.Pause]: 'jobs.lifecycle.pause',
    [JobCommand.Extend]: 'jobs.lifecycle.extend',
    [JobCommand.Close]: 'common.ui.close',
    [JobCommand.Archive]: 'jobs.lifecycle.archive',
    applications: 'navigation.admin.applications',
    statistics: 'navigation.employer.analytics',
    assign: 'employer.ui.assign-recruiter',
} as const;

export const jobBulkActions = [JobCommand.Pause, JobCommand.Extend, JobCommand.Close, JobCommand.Archive];
