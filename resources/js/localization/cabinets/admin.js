import { computed } from 'vue';
import { useLanguageStore } from '@/stores/language';

export function useCopy() {
    const { text: t } = useLanguageStore();
    return computed(() => ({
        layout: {
            brand: t('admin.layout.brand'),
            skipLink: t('navigation.skip'),
            navLabel: t('navigation.adminArea'),
            openNav: t('navigation.open'),
            closeNav: t('navigation.close'),
            userMenu: t('navigation.accountMenu'),
            backToSite: t('navigation.backToSite'),
            logout: t('navigation.logout'),
            soon: t('navigation.soon'),
            notices: t('navigation.notifications'),
            dismissNotice: t('navigation.dismissNotice'),
        },
        placeholder: {
            title: t('admin.placeholder.title'),
            message: t('admin.placeholder.message'),
            unknownTitle: t('admin.placeholder.unknownTitle'),
        },
        pages: {
            dashboard: { title: t('dashboard.admin.title'), description: t('dashboard.admin.description') },
            users: { title: t('navigation.admin.users'), description: t('admin.pages.users.description') },
            candidates: { title: t('navigation.employer.candidates'), description: t('admin.pages.candidates.description') },
            companies: { title: t('navigation.public.companies'), description: t('admin.pages.companies.description') },
            jobs: { title: t('navigation.employer.jobs'), description: t('admin.pages.jobs.description') },
            applications: { title: t('navigation.admin.applications'), description: t('admin.pages.applications.description') },
            moderation: { title: t('navigation.admin.moderation'), description: t('admin.pages.moderation.description') },
            verification: { title: t('navigation.admin.verification'), description: t('admin.pages.verification.description') },
            references: { title: t('navigation.admin.references'), description: t('admin.pages.references.description') },
            translations: { title: t('navigation.admin.translations'), description: t('admin.pages.translations.description') },
            content: { title: t('navigation.admin.content'), description: t('admin.pages.content.description') },
            analytics: { title: t('navigation.employer.analytics'), description: t('admin.pages.analytics.description') },
            monitoring: { title: t('navigation.admin.monitoring'), description: t('admin.pages.monitoring.description') },
            'audit-log': { title: t('navigation.admin.audit-log'), description: t('admin.pages.audit-log.description') },
            backup: { title: t('navigation.admin.backup'), description: t('admin.pages.backup.description') },
            settings: { title: t('navigation.employer.section.settings'), description: t('admin.pages.settings.description') },
        },
    }));
}
