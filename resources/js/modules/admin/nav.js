import { pagePath } from '../../router/pagePath.ts';
import { workspaceLinks } from '../../components/navigation/workspaceLinks.ts';
import { TranslationPermission } from '../../generated/enums/index.ts';

export const navSections = [
    {
        id: 'overview',
        icon: 'dashboard',
        labelKey: 'navigation.admin.section.overview',
        items: [
            { id: 'dashboard', icon: 'dashboard', labelKey: 'navigation.admin.dashboard', to: pagePath('admin.dashboard'), exact: true, status: 'ready', ability: 'admin.overview' },
        ],
    },
    {
        id: 'control',
        icon: 'settings',
        labelKey: 'navigation.admin.section.control',
        items: [
            { id: 'users', icon: 'candidates', labelKey: 'navigation.admin.users', to: pagePath('admin.users'), status: 'ready', ability: 'admin.users' },
            { id: 'candidates', icon: 'candidate-search', labelKey: 'navigation.admin.candidates', to: pagePath('admin.candidates'), status: 'ready', ability: 'admin.candidates' },
            { id: 'companies', icon: 'companies', labelKey: 'navigation.admin.companies', to: pagePath('admin.companies'), status: 'ready', ability: 'admin.companies' },
            { id: 'jobs', icon: 'jobs', labelKey: 'navigation.admin.jobs', to: pagePath('admin.jobs'), status: 'ready', ability: 'admin.jobs' },
            { id: 'applications', icon: 'document', labelKey: 'navigation.admin.applications', to: pagePath('admin.applications'), status: 'ready', ability: 'admin.jobs' },
        ],
    },
    {
        id: 'quality',
        icon: 'verification',
        labelKey: 'navigation.admin.section.quality',
        items: [
            { id: 'platform-quality', icon: 'lucide:chart-bar', labelKey: 'navigation.admin.platformQuality', to: pagePath('admin.platform-quality'), status: 'ready', ability: 'admin.quality' },
            { id: 'moderation', icon: 'security', labelKey: 'navigation.admin.moderation', to: pagePath('admin.moderation'), status: 'ready', ability: 'admin.moderation' },
            { id: 'verification', icon: 'verification', labelKey: 'navigation.admin.verification', to: pagePath('admin.verification'), status: 'ready', ability: 'admin.companies' },
            { id: 'contact-messages', icon: 'email', labelKey: 'navigation.admin.contact-messages', to: pagePath('admin.contact-messages'), status: 'ready', ability: 'admin.moderation' },
        ],
    },
    {
        id: 'localization',
        icon: 'languages',
        labelKey: 'navigation.admin.section.localization',
        items: [
            { id: 'translations', icon: 'languages', labelKey: 'navigation.admin.translations', to: pagePath('admin.translations'), status: 'ready', ability: TranslationPermission.View },
            { id: 'translation-dictionaries', icon: 'portfolio', labelKey: 'admin.translations.dictionaries.title', to: pagePath('admin.translation-dictionaries'), status: 'ready', ability: TranslationPermission.View },
            { id: 'languages', icon: 'languages', labelKey: 'navigation.admin.languages', to: pagePath('admin.languages'), status: 'ready', ability: TranslationPermission.ManageLanguages },
            { id: 'translation-terminology', icon: 'documents', labelKey: 'translations.settings.terminology.title', to: pagePath('admin.translation-terminology'), status: 'ready', ability: TranslationPermission.View },
            { id: 'references', icon: 'database', labelKey: 'navigation.admin.references', to: pagePath('admin.references'), status: 'ready', ability: 'admin.references' },
            { id: 'geography', icon: 'map', labelKey: 'navigation.admin.geography', to: pagePath('admin.geography'), status: 'ready', ability: 'admin.references' },
            { id: 'content', icon: 'layout', labelKey: 'navigation.admin.content', to: pagePath('admin.content'), status: 'ready', ability: 'admin.moderation' },
            { id: 'faq', icon: 'help', labelKey: 'navigation.footer.help', to: pagePath('admin.faq'), status: 'ready', ability: 'admin.moderation' },
        ],
    },
    {
        id: 'insight',
        icon: 'analytics',
        labelKey: 'navigation.admin.section.insight',
        items: [
            { id: 'analytics', icon: 'analytics', labelKey: 'navigation.admin.analytics', to: pagePath('admin.analytics'), status: 'ready', ability: 'admin.overview' },
            { id: 'monitoring', icon: 'monitoring', labelKey: 'navigation.admin.monitoring', to: pagePath('admin.monitoring'), status: 'ready', ability: 'admin.technical' },
            { id: 'audit-log', icon: 'audit', labelKey: 'navigation.admin.audit-log', to: pagePath('admin.audit-log'), status: 'ready', ability: 'admin.audit' },
        ],
    },
    {
        id: 'platform',
        icon: 'layout',
        labelKey: 'navigation.admin.section.platform',
        items: [
            { id: 'avatar-media', hidden: true, icon: 'photo-album', labelKey: 'admin.avatar-media.title', to: pagePath('admin.avatar-media'), status: 'ready', ability: 'admin.avatar-media' },
            { id: 'seo', icon: 'search', labelKey: 'navigation.admin.seo', to: pagePath('admin.seo'), status: 'ready', ability: 'admin.seo' },
            { id: 'backup', icon: 'backup', labelKey: 'navigation.admin.backup', to: pagePath('admin.backup'), status: 'ready', ability: 'admin.technical' },
            { id: 'settings', ...workspaceLinks.admin.profile, status: 'ready' },
            { id: 'themes', icon: 'palette', labelKey: 'navigation.admin.themes', to: pagePath('admin.themes'), status: 'ready', ability: 'admin.settings' },
            { id: 'page-sections', icon: 'layout', labelKey: 'navigation.admin.pageSections', to: pagePath('admin.page-sections'), status: 'ready', ability: 'admin.settings' },
        ],
    },
];
