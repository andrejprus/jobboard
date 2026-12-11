import { ApplicationStatus, CompanyVerificationStatus, InterviewStatus, JobLifecycle, OfferStatus, TaskStatus } from '@/generated/enums';
import type { IconName } from '@/components/icons/registry';

type StatusTone = 'neutral' | 'info' | 'success' | 'warning' | 'danger';
type StatusPresentation = { variant: StatusTone; icon: IconName };

export const jobLifecyclePresentation = {
    [JobLifecycle.Active]: { label: 'common.ui.active', variant: 'success', icon: 'success' },
    [JobLifecycle.Draft]: { label: 'offers.status.draft', variant: 'neutral', icon: 'draft' },
    [JobLifecycle.Paused]: { label: 'jobs.lifecycle.paused', variant: 'warning', icon: 'pause' },
    [JobLifecycle.Closed]: { label: 'common.ui.closed', variant: 'neutral', icon: 'archive' },
    [JobLifecycle.Archived]: { label: 'jobs.lifecycle.archived', variant: 'neutral', icon: 'archive' },
    [JobLifecycle.Expired]: { label: 'offers.status.expired', variant: 'warning', icon: 'time' },
} as const satisfies Record<JobLifecycle, StatusPresentation & { label: string }>;

const completed = { variant: 'success', icon: 'success' } as const;
const pending = { variant: 'warning', icon: 'time' } as const;
const rejected = { variant: 'danger', icon: 'error' } as const;
const reviewed = { variant: 'info', icon: 'view' } as const;
const sent = { variant: 'info', icon: 'send' } as const;
const statuses = {
    ...jobLifecyclePresentation,
    [ApplicationStatus.Pending]: pending,
    [ApplicationStatus.Sent]: sent,
    [ApplicationStatus.Viewed]: reviewed,
    [ApplicationStatus.Reviewed]: reviewed,
    [ApplicationStatus.Shortlisted]: { variant: 'info', icon: 'favorites' },
    [ApplicationStatus.Interview]: { variant: 'info', icon: 'interview' },
    [ApplicationStatus.Offer]: { variant: 'info', icon: 'documents' },
    [ApplicationStatus.OfferAccepted]: completed,
    [ApplicationStatus.Hired]: completed,
    [ApplicationStatus.Rejected]: rejected,
    [ApplicationStatus.Withdrawn]: { variant: 'neutral', icon: 'archive' },
    [CompanyVerificationStatus.DocumentsRequested]: { variant: 'warning', icon: 'documents' },
    [CompanyVerificationStatus.AdditionalInformationRequired]: { variant: 'warning', icon: 'documents' },
    [CompanyVerificationStatus.UnderReview]: reviewed,
    [CompanyVerificationStatus.Unverified]: { variant: 'neutral', icon: 'verification' },
    [CompanyVerificationStatus.Verified]: { variant: 'success', icon: 'verification' },
    [CompanyVerificationStatus.Revoked]: { variant: 'danger', icon: 'security' },
    [InterviewStatus.Invited]: { variant: 'info', icon: 'calendar' },
    [InterviewStatus.Accepted]: completed,
    [InterviewStatus.Declined]: rejected,
    [InterviewStatus.RescheduleRequested]: { variant: 'warning', icon: 'calendar' },
    [InterviewStatus.Cancelled]: rejected,
    [InterviewStatus.Completed]: completed,
    [OfferStatus.Approved]: completed,
    [TaskStatus.Open]: { variant: 'neutral', icon: 'tasks' },
    [TaskStatus.InProgress]: pending,
    [TaskStatus.Done]: completed,
    blocked: { variant: 'danger', icon: 'security' },
    error: rejected,
    submitted: sent,
    reviewing: reviewed,
    on_hold: jobLifecyclePresentation[JobLifecycle.Paused],
} as const satisfies Record<ApplicationStatus | CompanyVerificationStatus | InterviewStatus | JobLifecycle | OfferStatus | TaskStatus, StatusPresentation>
    & Readonly<Record<string, StatusPresentation>>;

export function getStatusPresentation(status: string): StatusPresentation | undefined {
    return Object.hasOwn(statuses, status) ? statuses[status as keyof typeof statuses] : undefined;
}
