import { computed } from 'vue';
import { useLanguageStore } from '@/stores/language';

export function useCopy() {
    const { text: t } = useLanguageStore();
    return computed(() => ({
        layout: {
            brand: t('employer.layout.brand'),
            workspace: t('employer.layout.workspace'),
            skipLink: t('navigation.skip'),
            navLabel: t('navigation.employerArea'),
            openNav: t('navigation.open'),
            closeNav: t('navigation.close'),
            userMenu: t('navigation.accountMenu'),
            backToSite: t('navigation.backToSite'),
            logout: t('navigation.logout'),
            postJob: t('navigation.postJob'),
            noCompany: t('navigation.company'),
            messages: t('navigation.employer.section.messages'),
            soon: t('navigation.soon'),
            notices: t('navigation.notifications'),
            dismissNotice: t('navigation.dismissNotice'),
        },
        placeholder: {
            title: t('admin.placeholder.title'),
            message: t('employer.placeholder.message'),
            unknownTitle: t('employer.layout.workspace'),
        },
        pages: {
            dashboard: { title: t('dashboard.employer.title'), description: t('employer.pages.dashboard.description') },
            company: { title: t('navigation.employer.company'), description: t('employer.pages.company.description') },
            candidates: { title: t('navigation.employer.candidates'), description: t('employer.pages.candidates.description') },
            pipeline: { title: t('navigation.employer.pipeline'), description: t('employer.pages.pipeline.description') },
            'talent-pool': { title: t('navigation.employer.talent-pool'), description: t('employer.pages.talent-pool.description') },
            calendar: { title: t('navigation.employer.calendar'), description: t('employer.pages.calendar.description') },
            tasks: { title: t('navigation.employer.tasks'), description: t('employer.pages.tasks.description') },
            notifications: { title: t('navigation.notifications'), description: t('employer.pages.notifications.description') },
            team: { title: t('navigation.employer.team'), description: t('employer.pages.team.description') },
            analytics: { title: t('navigation.employer.analytics'), description: t('employer.pages.analytics.description') },
            reports: { title: t('navigation.employer.reports'), description: t('employer.pages.reports.description') },
            settings: { title: t('navigation.employer.section.settings'), description: t('employer.pages.settings.description') },
        },
    }));
}
