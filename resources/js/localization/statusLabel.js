import { useLanguageStore } from '@/stores/language';

const statusMessages = {
    sent: 'candidate.status.sent',
    submitted: 'candidate.status.submitted',
    pending: 'candidate.status.pending',
    viewed: 'candidate.status.viewed',
    reviewed: 'candidate.status.reviewed',
    reviewing: 'candidate.status.reviewed',
    shortlisted: 'candidate.status.shortlisted',
    interview: 'candidate.status.interview',
    offer: 'candidate.status.offer',
    offer_accepted: 'offers.applicationStatus.offer_accepted',
    hired: 'candidate.status.hired',
    rejected: 'candidate.status.rejected',
    withdrawn: 'candidate.status.withdrawn',
    closed: 'candidate.status.closed',
    invited: 'candidate.status.invited',
    accepted: 'candidate.status.accepted',
    declined: 'candidate.status.declined',
    reschedule_requested: 'candidate.status.reschedule_requested',
    cancelled: 'candidate.status.cancelled',
    approved: 'candidate.status.approved',
};

export function statusLabel(status) {
    return Object.hasOwn(statusMessages, status) ? useLanguageStore().text(statusMessages[status], status) : status;
}
