// The candidate audience's lazy route tree (/candidate). Rules of this file:
//   - NO static imports: router/index.js imports it eagerly, so every static import here would
//     land in the public entry chunk. Layout and views are dynamic `import()`s (their own chunks).
//   - every route needs a `name` ('candidate.<page>'); a page that has a nav item uses the same path in nav.js
//   - routes not in the navigation (detail pages, forms) say so with `meta: { detail: true }`
// To register a page: copy a line, point `component` at the new view and drop `props`.
export const candidateRoutes = [
    {
        path: '/candidate',
        component: () => import('@/layouts/CandidateLayout.vue'),
        meta: { cabinet: 'candidate', requiresAuth: true },
        children: [
            { path: '', name: 'candidate.dashboard', component: () => import('./views/CandidateDashboardView.vue') },
            { path: 'jobs', name: 'candidate.jobs', component: () => import('./views/DiscoveryView.vue') },
            { path: 'recommendations', name: 'candidate.recommendations', component: () => import('./views/DiscoveryView.vue'), props: { mode: 'recommendations' } },
            { path: 'profile', name: 'candidate.profile', component: () => import('./views/ProfileView.vue') },
            { path: 'preferences', name: 'candidate.preferences', component: () => import('./preferences/PreferencesView.vue') },
            { path: 'resumes', name: 'candidate.resumes', component: () => import('./views/ResumesView.vue') },
            { path: 'applications', name: 'candidate.applications', component: () => import('./views/ApplicationsView.vue') },
            { path: 'favorites', name: 'candidate.favorites', component: () => import('./views/DiscoveryView.vue'), props: { mode: 'favorites' } },
            { path: 'saved-searches', name: 'candidate.saved-searches', component: () => import('./views/SavedSearchesView.vue') },
            { path: 'interviews', name: 'candidate.interviews', component: () => import('./views/InterviewsView.vue') },
            // legacy view, kept where it is
            { path: 'messages', name: 'candidate.messages', component: () => import('@/views/ChatView.vue') },
            { path: 'notifications', name: 'candidate.notifications', component: () => import('./views/NotificationsView.vue') },
            { path: 'statistics', name: 'candidate.statistics', component: () => import('./views/CandidateDashboardView.vue'), props: { statistics: true } },
            { path: 'privacy', name: 'candidate.privacy', component: () => import('./views/PrivacyView.vue') },
            { path: 'settings', name: 'candidate.settings', component: () => import('./views/SettingsView.vue') },
        ],
    },
];
