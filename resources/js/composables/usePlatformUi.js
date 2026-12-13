import { inject, provide, reactive } from 'vue';
import { loadPublicSettings } from '@/modules/public/api';
import { setDateFormats } from '@/localization/format';
import { hiddenPublicHeaderLinks, orderPublicNavigation, publicNav, publicNavIds } from '@/modules/public/nav';

export const platformUiChoices = {
    ui_density: ['compact', 'comfortable'],
    ui_card_radius: ['standard', 'soft'],
    ui_motion: ['standard', 'fast'],
    ui_sidebar_default: ['expanded', 'collapsed'],
};

export const platformUiSwitches = [
    'ui_navigation_search', 'ui_company_navigation', 'ui_home_categories', 'ui_home_companies',
    'ui_job_preview', 'ui_search_salary',
];

export const platformUiDefaults = Object.fromEntries([
    ...Object.entries(platformUiChoices).map(([key, options]) => [key, options[0]]),
    ['ui_brand_icon', 'jobs'],
    ...platformUiSwitches.map((key) => [key, true]),
]);

const platformUi = Symbol('platform-ui');
const registryIcon = /^(?:lucide|tabler):[a-z0-9]+(?:-[a-z0-9]+)*$/u;
const semanticIcon = /^[a-z0-9]+(?:-[a-z0-9]+)*$/u;

function createPlatformUi() {
    const settings = reactive({
        ...platformUiDefaults,
        public_header_order: [...publicNavIds],
        public_header_hidden: [],
        public_header_icons: Object.fromEntries(publicNav.map(({ id, icon }) => [id, icon])),
    });
    const display = reactive({ maintenanceBanner: '' });
    let request;

    function apply(values) {
        setDateFormats(values?.date_formats);
        for (const [key, options] of Object.entries(platformUiChoices)) {
            if (options.includes(values?.[key])) settings[key] = values[key];
        }
        const icon = values?.ui_brand_icon;
        if (typeof icon === 'string' && icon.length <= 100 && (icon === 'jobs' || icon === 'companies' || registryIcon.test(icon))) {
            settings.ui_brand_icon = icon;
        }
        for (const key of platformUiSwitches) {
            if (typeof values?.[key] === 'boolean') settings[key] = values[key];
        }
        if (typeof values?.maintenance_banner === 'string' || values?.maintenance_banner === null) {
            display.maintenanceBanner = values.maintenance_banner ?? '';
        }
        if (values?.public_header_order !== undefined) {
            settings.public_header_order = orderPublicNavigation(values.public_header_order).map(({ id }) => id);
        }
        if (values?.public_header_hidden !== undefined) {
            settings.public_header_hidden = hiddenPublicHeaderLinks(values.public_header_hidden);
        }
        if (values?.public_header_icons !== undefined) {
            settings.public_header_icons = Object.fromEntries(publicNav.map(({ id, icon }) => {
                const selected = values.public_header_icons?.[id];
                const valid = typeof selected === 'string' && selected.length <= 100
                    && (registryIcon.test(selected) || semanticIcon.test(selected));
                return [id, valid ? selected : icon];
            }));
        }
    }

    function load() {
        const initial = document.getElementById('public-settings');
        if (initial) {
            initial.remove();
            try {
                const values = JSON.parse(initial.textContent);
                if (values && Array.isArray(values.public_header_order) && platformUiChoices.ui_density.includes(values.ui_density)) {
                    apply(values);
                    request = Promise.resolve();
                }
            } catch { /* Fetch the current public projection if the document was truncated. */ }
        }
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
