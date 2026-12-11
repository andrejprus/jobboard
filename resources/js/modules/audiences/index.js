// The audience registry: the ONE place that knows which audiences ("cabinets") exist, where each
// one lives and how legacy URLs map onto them. It is imported by the auth store, the router guard
// and the public layout, so it ends up in the entry chunk: keep it tiny and free of imports.
//
// Rules for this file:
//   - no imports at all (certainly none from modules/admin, modules/candidate, modules/employer),
//   - nothing audience specific beyond the key, home path and label (nav items, page titles and
//     other copy live in each module's own nav.js / copy.js).

export const CABINETS = ['admin', 'employer', 'candidate'];

export const CABINET_HOME = { admin: '/admin', employer: '/employer', candidate: '/candidate' };

// Where a signed-in user with no known cabinet lands (the public job list).
export const DEFAULT_HOME = '/jobs';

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

// Old (pre-cabinet) URLs. Each keeps its route name, so `router.push({ name: 'chat' })` in a legacy
// view still works: the router guard redirects it to the signed-in user's own equivalent, keeping
// the query string (the chat page uses ?id=). `to` is one path for everybody, or one
// path per cabinet; `:name` segments are filled from the legacy route's params.
export const LEGACY_REDIRECTS = [
    { name: 'profile', path: '/profile', to: { candidate: '/candidate/profile', employer: '/employer/company', admin: '/admin/settings' } },
    { name: 'chat', path: '/chat', to: { candidate: '/candidate/messages', employer: '/employer/messages', admin: '/admin' } },
    { name: 'employer-dashboard', path: '/employer/dashboard', to: '/employer/jobs' },
    { name: 'candidate-search', path: '/employer/search', to: '/employer/candidate-search' },
    { name: 'job-create', path: '/jobs/create', to: '/employer/jobs/new' },
    { name: 'candidate-match', path: '/jobs/:id/match', to: '/employer/jobs/:id/matches' },
];

/** The destination path of a legacy redirect for this cabinet (or null when it has none). */
export function legacyTarget(entry, cabinet, params = {}) {
    const template = typeof entry.to === 'string' ? entry.to : entry.to[cabinet];
    if (!template) return null;
    return template.replace(/:(\w+)/g, (_, key) => encodeURIComponent(String(params[key] ?? '')));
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
                .filter((item) => (item.status !== 'planned' || dev) && (!item.ability || !can || can(item.ability)))
                .map((item) => ({ ...item, soon: item.status === 'planned' })),
        }))
        .filter((section) => section.items.length > 0);
}
