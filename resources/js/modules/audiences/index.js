import { pageTemplates } from '@/generated/pagePaths.ts';

// The public entry and each cabinet share route paths without loading cabinet views or navigation.
export const CABINETS = ['admin', 'employer', 'candidate'];

export const CABINET_HOME = { admin: pageTemplates['admin.dashboard'], employer: pageTemplates['employer.dashboard'], candidate: pageTemplates['candidate.dashboard'] };

// Where a signed-in user with no known cabinet lands (the public job list).
export const DEFAULT_HOME = pageTemplates.jobs;

// The one link the public header shows a signed-in user.
export const CABINET_LABEL_KEYS = {
    admin: 'navigation.workspace.admin',
    employer: 'navigation.workspace.employer',
    candidate: 'navigation.workspace.candidate',
};

/**
 * Which cabinet a user works in. `GET /api/user` sends `cabinet`; until it does, the stored
 * `role` decides ('seeker' is the candidate's stored role). Unknown values give null.
 */
export function cabinetOf(user) {
    const raw = user?.cabinet ?? (user?.role === 'seeker' ? 'candidate' : user?.role);
    const value = raw === 'seeker' ? 'candidate' : raw;
    return CABINETS.includes(value) ? value : null;
}

export function homePath(cabinet) {
    return CABINET_HOME[cabinet] ?? DEFAULT_HOME;
}

/** The cabinet a path belongs to ('/admin', '/admin/users' -> 'admin'), or null for public paths. */
export function cabinetOfPath(path) {
    if (typeof path !== 'string') return null;
    const root = path.split(/[?#]/)[0];
    return CABINETS.find((c) => root === CABINET_HOME[c] || root.startsWith(`${CABINET_HOME[c]}/`)) ?? null;
}

export function navigationItemIsActive(currentPath, item) {
    return pathIsActive(currentPath, item.to, item);
}

/** Is `to` the page the user is on? `exact` items (dashboards) only match their own path. */
export function pathIsActive(currentPath, to, { exact = false, activePaths = [] } = {}) {
    return [to, ...activePaths].some((path) => typeof path === 'string'
        && (currentPath === path || (!exact && currentPath.startsWith(`${path}/`))));
}

/**
 * The navigation a user may see, from a module's nav.js `navSections`:
 *   - items with `status: 'planned'` are shown only in development builds, flagged `soon`
 *     (production builds hide them; `import.meta.env.DEV` is replaced by `false` at build time),
 *   - items with an `ability` need `can(ability)` (so does everything when `can` is given),
 *   - sections left with no items disappear.
 */
export function visibleNav(sections, { can, dev = import.meta.env.DEV } = {}) {
    return sections
        .map((section) => ({
            ...section,
            items: section.items
                .filter((item) => !item.hidden && (item.status !== 'planned' || dev) && (!item.ability || !can || can(item.ability)))
                .map((item) => ({ ...item, soon: item.status === 'planned' })),
        }))
        .filter((section) => section.items.length > 0);
}
