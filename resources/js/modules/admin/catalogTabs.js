import { Cabinet, CompanyStatus } from '@/generated/enums';
import { readableValue } from './workbench';

const roleTabs = { field: 'role', group: 'cabinet', label: 'common.ui.role', all: 'admin.ui.all-roles',
    values: [Cabinet.Candidate, Cabinet.Employer, Cabinet.Admin] };
const companyTabs = { field: 'company_status', group: 'company_status', label: 'company.management.companyStatus',
    values: Object.values(CompanyStatus) };
const statuses = (group) => ({ field: 'status', group });
export const catalogTabs = {
    users: roleTabs, companies: companyTabs, verification: companyTabs,
    jobs: statuses('job_lifecycle'), applications: statuses('application_status'), moderation: statuses('report_status'),
};

const icons = {
    all: 'lucide:layers', candidate: 'profile', employer: 'companies', admin: 'security',
    draft: 'edit', active: 'status-active', inactive: 'status-blocked', suspended: 'lucide:pause',
    archived: 'lucide:archive', paused: 'lucide:pause', closed: 'lucide:lock', expired: 'lucide:clock',
    pending: 'lucide:clock', viewed: 'view', reviewed: 'verification', shortlisted: 'lucide:star',
    interview: 'calendar', offer: 'document', offer_accepted: 'verification', hired: 'jobs',
    rejected: 'lucide:circle-x', withdrawn: 'lucide:undo-2', open: 'document', resolved: 'verification', dismissed: 'close',
};

export function tabItems(config, statuses, meta, language) {
    if (!config) return [];
    const counts = meta?.[config.field + '_counts'];
    return ['all', ...(config.values ?? statuses)].map(id => ({
        id, icon: icons[id] ?? 'filters', count: counts?.[id],
        label: id === 'all' ? language.text(config.all ?? 'common.ui.all-statuses')
            : readableValue(config.field, id, language, config.group),
    }));
}
