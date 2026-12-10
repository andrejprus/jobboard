// The candidate audience's lazy route tree (/candidate). Rules of this file:
//   - NO static imports: router/index.js imports it eagerly, so every static import here would
//     land in the public entry chunk. Layout and views are dynamic `import()`s (their own chunks).
//   - every route needs a `name` ('candidate.<page>'); a page that has a nav item uses the same path in nav.js
//   - routes not in the navigation (detail pages, forms) say so with `meta: { detail: true }`
// To register a page: copy a line, point `component` at the new view and drop `props`.
export const candidateRoutes = [
    {
        path: '/candidate',
        component: () => import('@/components/layouts/CandidateLayout.vue'),
        meta: { cabinet: 'candidate', requiresAuth: true },
        children: [
            { path: '', name: 'candidate.dashboard', component: () => import('./pages/CandidateDashboard.vue') },
            { path: 'onboarding', name: 'candidate.onboarding', component: () => import('../onboarding/pages/OnboardingView.vue'), props: { audience: 'candidate' }, meta: { ability: 'profile.own' } },
            { path: 'jobs', name: 'candidate.jobs', component: () => import('../jobs/pages/JobIndex.vue'), props: { candidate: true } },
            { path: 'recommendations', name: 'candidate.recommendations', component: () => import('../jobs/pages/DiscoveryView.vue'), props: { mode: 'recommendations' } },
            { path: 'profile', name: 'candidate.profile', component: () => import('../candidate-profile/pages/ProfileView.vue') },
            { path: 'preferences', name: 'candidate.preferences', component: () => import('../candidate-preferences/pages/PreferencesView.vue'), meta: { ability: 'profile.own' } },
            { path: 'resumes', name: 'candidate.resumes', component: () => import('../resumes/pages/ResumesView.vue') },
            { path: 'applications', name: 'candidate.applications', component: () => import('../applications/pages/CandidateApplicationsView.vue') },
            { path: 'favorites', name: 'candidate.favorites', component: () => import('../jobs/pages/DiscoveryView.vue'), props: { mode: 'favorites' } },
            { path: 'saved-searches', name: 'candidate.saved-searches', component: () => import('../jobs/pages/SavedSearchesView.vue') },
            { path: 'saved-searches/matches', name: 'candidate.saved-matches', component: () => import('../jobs/pages/DiscoveryView.vue'), props: { mode: 'saved-matches' }, meta: { detail: true } },
            { path: 'interviews', name: 'candidate.interviews', component: () => import('../interviews/pages/InterviewsView.vue') },
            { path: 'offers', name: 'candidate.offers', component: () => import('../offers/pages/CandidateOffersView.vue'), meta: { ability: 'applications.own' } },
            { path: 'messages', name: 'candidate.messages', component: () => import('@/modules/messaging/pages/ChatView.vue') },
            { path: 'notifications', name: 'candidate.notifications', component: () => import('../notifications/pages/CandidateNotificationsView.vue') },
            { path: 'statistics', name: 'candidate.statistics', component: () => import('./pages/CandidateStatisticsView.vue') },
            { path: 'privacy', name: 'candidate.privacy', component: () => import('../settings/pages/CandidatePrivacyView.vue') },
            { path: 'settings', name: 'candidate.settings', component: () => import('../settings/pages/CandidateSettingsView.vue') },
        ],
    },
];
