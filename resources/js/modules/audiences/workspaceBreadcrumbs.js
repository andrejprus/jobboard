import { pageTemplates } from '@/generated/pagePaths.ts';

const workspaces = {
    admin: { labelKey: 'navigation.workspace.admin', icon: 'admin' },
    candidate: { labelKey: 'navigation.workspace.candidate', icon: 'candidate' },
    employer: { labelKey: 'navigation.workspace.employer', icon: 'jobs' },
};

// Only pages outside the sidebar need their own label and parent.
const details = {
    'candidate.saved-matches': { parent: 'candidate.saved-searches', labelKey: 'candidate.dashboard.savedSearchMatches', icon: 'search' },
    'employer.jobs.new': { parent: 'employer.jobs', labelKey: 'common.ui.create-vacancy', icon: 'add' },
    'employer.jobs.drafts': { parent: 'employer.jobs', labelKey: 'jobForm.ui.my-vacancy-drafts', icon: 'draft' },
    'employer.jobs.show': { parent: 'employer.jobs', labelKey: 'common.ui.vacancy-details', icon: 'jobs' },
    'employer.jobs.edit': { parent: 'employer.jobs', labelKey: 'common.ui.edit-vacancy', icon: 'edit' },
    'employer.jobs.matches': { parent: 'employer.jobs', labelKey: 'employer.ui.candidate-matches', icon: 'candidate-search' },
    'employer.alerts': { parent: 'employer.saved-searches', labelKey: 'common.ui.resume-alerts', icon: 'notifications' },
    'employer.candidates.compare': { parent: 'employer.candidates', labelKey: 'employer.ui.compare-applicant-scorecards', icon: 'comparison' },
    'employer.candidate-detail': { parent: 'employer.candidate-search', labelKey: 'common.ui.candidate', icon: 'candidate' },
    'employer.applications.show': { parent: 'employer.candidates', labelKey: 'common.ui.application-details', icon: 'document' },
};

export function workspaceBreadcrumbs(route, { sections, company, navSections = sections }, t) {
    const cabinet = route.meta?.cabinet;
    const workspace = workspaces[cabinet];
    if (!workspace) return [];

    const dashboard = cabinet + '.dashboard';
    const item = ({ labelKey, icon }) => ({ label: t(labelKey), icon });
    if (route.name === dashboard) return [item(workspace)];

    // Only the role layout knows which links are allowed for this user and company.
    const visible = sections.flatMap(section => section.items);
    const companyId = route.query?.company_id;
    const query = cabinet === 'employer' && company?.id && companyId === String(company.id)
        ? { company_id: companyId } : undefined;
    const trail = [];
    function addParent(name, display) {
        const link = visible.find(entry => entry.to === pageTemplates[name]);
        if (link) trail.push({ ...item(display ?? link), to: query ? { name, query } : { name } });
    }
    addParent(dashboard, workspace);
    const detail = details[route.name];
    if (detail) addParent(detail.parent);

    // Keep the current, non-clickable title stable while employer memberships load.
    const pages = navSections === sections ? visible : navSections.flatMap(section => section.items);
    const current = detail ?? pages.find(entry => entry.to === pageTemplates[route.name]);
    trail.push(item(current ?? { labelKey: 'errors.workspaceUnavailable', icon: 'warning' }));
    return trail;
}
