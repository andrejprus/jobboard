import { computed } from 'vue';
import { useLanguageStore } from '@/stores/language';

export function useCopy() {
    const { text: t } = useLanguageStore();
    return computed(() => ({
        layout: {
            brand: t('navigation.workspace.candidate'),
            skipLink: t('navigation.skip'),
            navLabel: t('navigation.candidateArea'),
            mobileNavLabel: t('candidate.layout.mobileNavLabel'),
            userMenu: t('navigation.accountMenu'),
            backToSite: t('navigation.backToSite'),
            logout: t('navigation.logout'),
            soon: t('navigation.soon'),
            notices: t('navigation.notifications'),
            dismissNotice: t('navigation.dismissNotice'),
            profileCompleteness: t('candidate.ui.profile-completeness'),
        },
        pages: {},
    }));
}
