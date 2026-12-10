import { TranslationPermission } from '@/generated/enums';

export const adminRoutes = [
    {
        path: '/admin',
        component: () => import('@/components/layouts/AdminLayout.vue'),
        meta: { cabinet: 'admin', requiresAuth: true },
        children: [
            { path: '', name: 'admin.dashboard', component: () => import('./pages/AdminDashboardView.vue'), props: { page: 'dashboard' }, meta: { ability: 'admin.overview' } },
            { path: 'users', name: 'admin.users', component: () => import('./pages/AdminCatalogView.vue'), props: { page: 'users' }, meta: { ability: 'admin.users' } },
            { path: 'candidates', name: 'admin.candidates', component: () => import('./pages/AdminCatalogView.vue'), props: { page: 'candidates' }, meta: { ability: 'admin.candidates' } },
            { path: 'companies', name: 'admin.companies', component: () => import('./pages/AdminCatalogView.vue'), props: { page: 'companies' }, meta: { ability: 'admin.companies' } },
            { path: 'jobs', name: 'admin.jobs', component: () => import('./pages/AdminCatalogView.vue'), props: { page: 'jobs' }, meta: { ability: 'admin.jobs' } },
            { path: 'applications', name: 'admin.applications', component: () => import('./pages/AdminCatalogView.vue'), props: { page: 'applications' }, meta: { ability: 'admin.jobs' } },
            { path: 'moderation', name: 'admin.moderation', component: () => import('./pages/AdminCatalogView.vue'), props: { page: 'moderation' }, meta: { ability: 'admin.moderation' } },
            { path: 'verification', name: 'admin.verification', component: () => import('./pages/AdminCatalogView.vue'), props: { page: 'verification' }, meta: { ability: 'admin.companies' } },
            { path: 'references', name: 'admin.references', component: () => import('./pages/AdminReferenceView.vue'), props: { page: 'references' }, meta: { ability: 'admin.references' } },
            { path: 'geography', name: 'admin.geography', component: () => import('./pages/AdminGeographyView.vue'), meta: { ability: 'admin.references' } },
            { path: 'translations', name: 'admin.translations', component: () => import('./pages/AdminTranslationWorkspace.vue'), meta: { ability: TranslationPermission.View } },
            { path: 'translation-dictionaries', name: 'admin.translation-dictionaries', component: () => import('./pages/AdminDictionaryTranslations.vue'), meta: { ability: TranslationPermission.View } },
            { path: 'languages', name: 'admin.languages', component: () => import('./pages/AdminLanguageView.vue'), props: { page: 'translations' }, meta: { ability: TranslationPermission.ManageLanguages } },
            { path: 'translation-terminology', name: 'admin.translation-terminology', component: () => import('./pages/AdminTranslationTerminology.vue'), meta: { ability: TranslationPermission.View } },
            { path: 'content', name: 'admin.content', component: () => import('./pages/AdminContentView.vue'), props: { page: 'content' }, meta: { ability: 'admin.moderation' } },
            { path: 'faq', name: 'admin.faq', component: () => import('./pages/AdminContentView.vue'), props: { faq: true }, meta: { ability: 'admin.moderation' } },
            { path: 'contact-messages', name: 'admin.contact-messages', component: () => import('./pages/AdminContactMessagesView.vue'), meta: { ability: 'admin.moderation' } },
            { path: 'analytics', name: 'admin.analytics', component: () => import('./pages/AdminDashboardView.vue'), props: { page: 'analytics' }, meta: { ability: 'admin.overview' } },
            { path: 'monitoring', name: 'admin.monitoring', component: () => import('./pages/AdminMonitoringView.vue'), props: { page: 'monitoring' }, meta: { ability: 'admin.technical' } },
            { path: 'audit-log', name: 'admin.audit-log', component: () => import('./pages/AdminCatalogView.vue'), props: { page: 'audit-log' }, meta: { ability: 'admin.audit' } },
            { path: 'backup', name: 'admin.backup', component: () => import('./pages/AdminBackupView.vue'), props: { page: 'backup' }, meta: { ability: 'admin.technical' } },
            { path: 'settings', name: 'admin.settings', component: () => import('../settings/pages/AdminSettingsView.vue'), props: { page: 'settings' }, meta: { ability: 'admin.settings' } },
        ],
    },
];
