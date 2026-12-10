import { JobLifecycle } from '@/generated/enums';
import type { IconName } from '@/components/icons/registry';

type StatusTone = 'neutral' | 'info' | 'success' | 'warning' | 'danger';

export const jobLifecyclePresentation = {
    [JobLifecycle.Active]: { label: 'common.ui.active', variant: 'success', icon: 'success' },
    [JobLifecycle.Draft]: { label: 'offers.status.draft', variant: 'neutral', icon: 'draft' },
    [JobLifecycle.Paused]: { label: 'jobs.lifecycle.paused', variant: 'warning', icon: 'pause' },
    [JobLifecycle.Closed]: { label: 'common.ui.closed', variant: 'neutral', icon: 'archive' },
    [JobLifecycle.Archived]: { label: 'jobs.lifecycle.archived', variant: 'neutral', icon: 'archive' },
    [JobLifecycle.Expired]: { label: 'offers.status.expired', variant: 'warning', icon: 'time' },
} as const satisfies Record<JobLifecycle, { label: string; variant: StatusTone; icon: IconName }>;
