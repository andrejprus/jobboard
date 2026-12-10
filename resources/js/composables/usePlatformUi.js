import { inject, provide, reactive } from 'vue';
import { loadPublicSettings } from '@/modules/public/api';

export const platformUiChoices = {
    ui_density: ['compact', 'comfortable'],
    ui_card_radius: ['standard', 'soft'],
    ui_motion: ['standard', 'fast'],
    ui_sidebar_default: ['expanded', 'collapsed'],
    ui_brand_icon: ['jobs', 'companies'],
};

export const platformUiSwitches = [
    'ui_navigation_search', 'ui_company_navigation', 'ui_home_categories', 'ui_home_companies',
    'ui_job_preview', 'ui_search_salary',
];

export const platformUiDefaults = Object.fromEntries([
    ...Object.entries(platformUiChoices).map(([key, options]) => [key, options[0]]),
    ...platformUiSwitches.map((key) => [key, true]),
]);

const platformUi = Symbol('platform-ui');

function createPlatformUi() {
    const settings = reactive({ ...platformUiDefaults });
    const display = reactive({ maintenanceBanner: '' });
    let request;

    function apply(values) {
        for (const [key, options] of Object.entries(platformUiChoices)) {
            if (options.includes(values?.[key])) settings[key] = values[key];
        }
        for (const key of platformUiSwitches) {
            if (typeof values?.[key] === 'boolean') settings[key] = values[key];
        }
        if (typeof values?.maintenance_banner === 'string' || values?.maintenance_banner === null) {
            display.maintenanceBanner = values.maintenance_banner ?? '';
        }
    }

    function load() {
        request ??= loadPublicSettings()
            .then(({ data }) => apply(data?.data))
            .catch(() => { request = undefined; });
        return request;
    }

    return { settings, get maintenanceBanner() { return display.maintenanceBanner; }, apply, load };
}

export function providePlatformUi() {
    const instance = createPlatformUi();
    provide(platformUi, instance);
    return instance;
}

export function usePlatformUi() {
    return inject(platformUi, createPlatformUi, true);
}
