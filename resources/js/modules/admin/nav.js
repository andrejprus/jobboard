import { workspaceLinks } from '../../components/navigation/workspaceLinks.ts';
import { TranslationPermission } from '../../generated/enums/index.ts';

export const navSections = [
    {
        id: 'overview',
        label: 'Overview',
        items: [
            { id: 'dashboard', icon: 'dashboard', label: 'Dashboard', to: '/admin', exact: true, status: 'ready', ability: 'admin.overview' },
        ],
    },
    {
        id: 'control',
        label: 'Control',
        items: [
            { id: 'users', icon: 'candidates', label: 'Users', to: '/admin/users', status: 'ready', ability: 'admin.users' },
            { id: 'candidates', icon: 'candidate', label: 'Candidates', to: '/admin/candidates', status: 'ready', ability: 'admin.candidates' },
            { id: 'companies', icon: 'companies', label: 'Companies', to: '/admin/companies', status: 'ready', ability: 'admin.companies' },
            { id: 'jobs', icon: 'jobs', label: 'Jobs', to: '/admin/jobs', status: 'ready', ability: 'admin.jobs' },
            { id: 'applications', icon: 'documents', label: 'Applications', to: '/admin/applications', status: 'ready', ability: 'admin.jobs' },
        ],
    },
    {
        id: 'quality',
        label: 'Quality & Trust',
        items: [
            { id: 'moderation', icon: 'security', label: 'Moderation', to: '/admin/moderation', status: 'ready', ability: 'admin.moderation' },
            { id: 'verification', icon: 'verification', label: 'Verification', to: '/admin/verification', status: 'ready', ability: 'admin.companies' },
            { id: 'contact-messages', icon: 'email', label: 'Contact messages', to: '/admin/contact-messages', status: 'ready', ability: 'admin.moderation' },
        ],
    },
    {
        id: 'localization',
        labelKey: 'navigation.admin.section.localization',
        items: [
            { id: 'translations', icon: 'languages', label: 'Translations', to: '/admin/translations', status: 'ready', ability: TranslationPermission.View },
            { id: 'translation-dictionaries', icon: 'portfolio', labelKey: 'admin.translations.dictionaries.title', to: '/admin/translation-dictionaries', status: 'ready', ability: TranslationPermission.View },
            { id: 'languages', icon: 'website', label: 'Languages', to: '/admin/languages', status: 'ready', ability: TranslationPermission.ManageLanguages },
            { id: 'translation-terminology', icon: 'documents', labelKey: 'translations.settings.terminology.title', to: '/admin/translation-terminology', status: 'ready', ability: TranslationPermission.View },
            { id: 'references', icon: 'portfolio', label: 'Reference data', to: '/admin/references', status: 'ready', ability: 'admin.references' },
            { id: 'geography', icon: 'website', label: 'Geography', to: '/admin/geography', status: 'ready', ability: 'admin.references' },
            { id: 'content', icon: 'documents', label: 'Content', to: '/admin/content', status: 'ready', ability: 'admin.moderation' },
        ],
    },
    {
        id: 'insight',
        label: 'Insight & Security',
        items: [
            { id: 'analytics', icon: 'analytics', label: 'Analytics', to: '/admin/analytics', status: 'ready', ability: 'admin.overview' },
            { id: 'monitoring', icon: 'monitoring', label: 'Monitoring', to: '/admin/monitoring', status: 'ready', ability: 'admin.technical' },
            { id: 'audit-log', icon: 'history', label: 'Audit log', to: '/admin/audit-log', status: 'ready', ability: 'admin.audit' },
        ],
    },
    {
        id: 'platform',
        label: 'Platform',
        items: [
            { id: 'backup', icon: 'backup', label: 'Backup', to: '/admin/backup', status: 'ready', ability: 'admin.technical' },
            { id: 'settings', ...workspaceLinks.admin.profile, label: 'Settings', status: 'ready' },
        ],
    },
];
