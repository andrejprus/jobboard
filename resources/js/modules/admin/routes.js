import { TranslationPermission } from '@/generated/enums/bootstrap';

const loadCatalog = () => import('./pages/AdminCatalogView.vue');
const loadDashboard = () => import('./pages/AdminDashboardView.vue');
const loadContent = () => import('./pages/AdminContentView.vue');

export const adminRoutes = [
    {
        path: '/admin',
        component: () => import('@/components/layouts/AdminLayout.vue'),
        meta: { cabinet: 'admin', requiresAuth: true },
        children: [
            { path: '', name: 'admin.dashboard', component: loadDashboard, props: { page: 'dashboard' }, meta: { ability: 'admin.overview' } },
            { path: 'users', name: 'admin.users', component: loadCatalog, props: { page: 'users' }, meta: { ability: 'admin.users' } },
            { path: 'candidates', name: 'admin.candidates', component: loadCatalog, props: { page: 'candidates' }, meta: { ability: 'admin.candidates' } },
            { path: 'companies', name: 'admin.companies', component: loadCatalog, props: { page: 'companies' }, meta: { ability: 'admin.companies' } },
            { path: 'jobs', name: 'admin.jobs', component: loadCatalog, props: { page: 'jobs' }, meta: { ability: 'admin.jobs' } },
            { path: 'applications', name: 'admin.applications', component: loadCatalog, props: { page: 'applications' }, meta: { ability: 'admin.jobs' } },
            { path: 'moderation', name: 'admin.moderation', component: loadCatalog, props: { page: 'moderation' }, meta: { ability: 'admin.moderation' } },
            { path: 'verification', name: 'admin.verification', component: loadCatalog, props: { page: 'verification' }, meta: { ability: 'admin.companies' } },
            { path: 'references', name: 'admin.references', component: () => import('./pages/AdminReferenceView.vue'), props: { page: 'references' }, meta: { ability: 'admin.references' } },
            { path: 'geography', name: 'admin.geography', component: () => import('./pages/AdminGeographyView.vue'), meta: { ability: 'admin.references' } },
            { path: 'translations', name: 'admin.translations', component: () => import('./pages/AdminTranslationWorkspace.vue'), meta: { ability: TranslationPermission.View } },
            { path: 'translation-dictionaries', name: 'admin.translation-dictionaries', component: () => import('./pages/AdminDictionaryTranslations.vue'), meta: { ability: TranslationPermission.View } },
            { path: 'languages', name: 'admin.languages', component: () => import('./pages/AdminLanguageView.vue'), props: { page: 'translations' }, meta: { ability: TranslationPermission.ManageLanguages } },
            { path: 'translation-terminology', name: 'admin.translation-terminology', component: () => import('./pages/AdminTranslationTerminology.vue'), meta: { ability: TranslationPermission.View } },
            { path: 'content', name: 'admin.content', component: loadContent, props: { page: 'content' }, meta: { ability: 'admin.moderation' } },
            { path: 'faq', name: 'admin.faq', component: loadContent, props: { faq: true }, meta: { ability: 'admin.moderation' } },
            { path: 'contact-messages', name: 'admin.contact-messages', component: () => import('./pages/AdminContactMessagesView.vue'), meta: { ability: 'admin.moderation' } },
            { path: 'analytics', name: 'admin.analytics', component: loadDashboard, props: { page: 'analytics' }, meta: { ability: 'admin.overview' } },
            { path: 'monitoring', name: 'admin.monitoring', component: () => import('./pages/AdminMonitoringView.vue'), props: { page: 'monitoring' }, meta: { ability: 'admin.technical' } },
            { path: 'audit-log', name: 'admin.audit-log', component: loadCatalog, props: { page: 'audit-log' }, meta: { ability: 'admin.audit' } },
            { path: 'backup', name: 'admin.backup', component: () => import('./pages/AdminBackupView.vue'), props: { page: 'backup' }, meta: { ability: 'admin.technical' } },
            { path: 'avatar-media', name: 'admin.avatar-media', component: () => import('./pages/AdminAvatarMediaView.vue'), meta: { ability: 'admin.avatar-media' } },
            { path: 'seo', name: 'admin.seo', component: () => import('./pages/AdminSeoView.vue'), meta: { ability: 'admin.seo' } },
            { path: 'settings', name: 'admin.settings', component: () => import('../settings/pages/AdminSettingsView.vue'), props: { page: 'settings' }, meta: { ability: 'admin.settings' } },
            { path: 'themes', name: 'admin.themes', component: () => import('../settings/pages/AdminThemeView.vue'), meta: { ability: 'admin.settings' } },
            { path: 'page-sections', name: 'admin.page-sections', component: () => import('../settings/pages/AdminJobDetailSectionsView.vue'), meta: { ability: 'admin.settings' } },
            { path: 'platform-quality', name: 'admin.platform-quality', component: () => import('../settings/pages/AdminPlatformQualityView.vue'), meta: { ability: 'admin.quality' } },
        ],
    },
];
