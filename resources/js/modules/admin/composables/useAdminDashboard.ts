import { shallowRef, watch } from 'vue';
import { DashboardPeriod } from '@/generated/enums';
import { useLanguageStore } from '@/stores/language';
import { loadAdminDashboard } from '../api';
import { useAdminQuery } from './useAdminQuery';

export interface DashboardSelection {
    period: DashboardPeriod;
    locale?: string;
    category?: number;
    company?: number;
    country_code?: string;
    region_id?: number;
    city_id?: number;
}

export function useAdminDashboard() {
    const language = useLanguageStore();
    const requested = shallowRef<DashboardSelection>({ period: DashboardPeriod.All });
    const dashboard = useAdminQuery(signal => loadAdminDashboard({
        params: requested.value, signal, cache: false,
    }));

    function apply(selection: DashboardSelection) {
        requested.value = selection;
        return dashboard.load();
    }

    watch(() => language.current, dashboard.load, { immediate: true });

    return { ...dashboard, requested, apply };
}
