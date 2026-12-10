import { computed } from 'vue';
import { useLanguageStore } from '@/stores/language';
import { formatNumber } from '@/localization/format';

export function useComponentCopy() {
    const language = useLanguageStore();
    const { text: t } = language;
    const number = (value) => formatNumber(value, undefined, language.current);

    return computed(() => ({
        loading: t('components.loading'),
        retry: t('jobs.search.retry'),
        dismiss: t('navigation.dismissNotice'),
        notificationsRegion: t('navigation.notifications'),
        noData: t('components.noData'),
        emptyTitle: t('components.emptyTitle'),
        errorTitle: t('components.errorTitle'),
        table: {
            previous: t('jobs.search.previous'),
            next: t('jobs.search.next'),
            pagination: t('common.ui.pagination'),
            number,
            page: (page, lastPage) => t('components.table.page', undefined, { page: number(page), lastPage: number(lastPage) }),
            total: (total) => t('components.table.total', undefined, { total: number(total) }),
            sortedAscending: t('components.table.sortedAscending'),
            sortedDescending: t('components.table.sortedDescending'),
        },
        chart: {
            tableCaption: (title) => t('components.chart.tableCaption', undefined, { title }),
            labelHeader: t('components.chart.labelHeader'),
            valueHeader: t('components.chart.valueHeader'),
        },
        trend: {
            up: t('components.trend.up'),
            down: t('components.trend.down'),
            flat: t('components.trend.flat'),
        },
    }));
}
