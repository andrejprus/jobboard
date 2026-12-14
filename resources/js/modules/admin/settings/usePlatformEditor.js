import { computed, onMounted, onScopeDispose, reactive, ref, shallowRef, watch } from 'vue';
import { usePlatformUi, platformUiDefaults } from '@/composables/usePlatformUi';
import { validationErrors } from '@/components/forms/validationErrors';
import { loadPlatformSettings, savePlatformSettings } from '@/modules/settings/api';
import { publicNav, publicNavIds } from '@/modules/public/nav';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import actionAppearance from '../../../../../database/data/forms/input-actions.json';

function defaultActions() {
    return { hide_clear: [], enable_copy: [], copy_first: false, overrides: [],
        variant: actionAppearance.variants[0], clear_icon: actionAppearance.clear_icons[0] };
}

function initialValues() {
    return {
        registration_enabled: true, maintenance_banner: '', candidate_headline_label: 'headline',
        public_header_order: [...publicNavIds], public_header_hidden: [],
        public_header_icons: Object.fromEntries(publicNav.map(({ id, icon }) => [id, icon])),
        candidate_headline_clearable: true, candidate_headline_max: undefined,
        candidate_field_actions: defaultActions(), job_field_actions: { ...defaultActions(), enable_reset: [] },
        date_formats: {}, ...platformUiDefaults, revision: undefined,
    };
}

const panels = [
    { id: 'general', label: 'admin.ui.platform-settings', icon: 'settings', fields: ['registration_enabled', 'maintenance_banner', 'candidate_headline_'] },
    { id: 'appearance', label: 'admin.appearance.title', icon: 'palette', fields: ['ui_'] },
    { id: 'navigation', label: 'navigation.order.title', icon: 'menu', fields: ['public_header_'] },
    { id: 'dates', label: 'admin.settings.dateFormats', icon: 'calendar', fields: ['date_formats'] },
    { id: 'field-actions', label: 'common.ui.actions', icon: 'edit', fields: ['candidate_field_actions', 'job_field_actions'] },
    { id: 'datasets', label: 'admin.seedData.title', icon: 'category', fields: [] },
];

export function usePlatformEditor() {
    const platform = usePlatformUi();
    const { text: t } = useLanguageStore();
    const values = reactive(initialValues());
    const headlineBounds = shallowRef();
    const baseline = shallowRef();
    const loaded = computed(() => Boolean(baseline.value));
    const loading = ref(false);
    const busy = ref(false);
    const conflict = ref(false);
    const saved = ref(false);
    const errors = ref({});
    const error = ref('');
    let disposed = false;
    const changedKeys = computed(() => loaded.value
        ? Object.keys(values).filter(key => JSON.stringify(values[key]) !== JSON.stringify(baseline.value[key])) : []);
    const registrationChanged = computed(() => loaded.value && baseline.value.registration_enabled !== values.registration_enabled);
    const changed = computed(() => changedKeys.value.length > 0);
    const groups = computed(() => panels.map(({ fields, ...group }) => ({
        ...group, changed: changedKeys.value.some(key => fields.some(prefix => key.startsWith(prefix))),
    })));

    function apply(settings) {
        headlineBounds.value = settings.candidate_headline_bounds;
        const next = initialValues();
        for (const key of Object.keys(next)) {
            if (Object.hasOwn(settings, key)) next[key] = settings[key];
        }
        baseline.value = structuredClone(next);
        Object.assign(values, next);
        conflict.value = false;
    }

    watch(() => Object.fromEntries(Object.entries(values).map(([field, value]) => [field, JSON.stringify(value)])), (current, previous) => {
        if (changed.value) saved.value = false;
        if (conflict.value || busy.value || loading.value) return;
        for (const key of Object.keys(errors.value)) {
            const field = key.split('.')[0];
            if (current[field] !== previous[field]) delete errors.value[key];
        }
        if (!Object.keys(errors.value).length) error.value = '';
    });

    function undo() {
        if (busy.value || !loaded.value) return;
        Object.assign(values, structuredClone(baseline.value));
        errors.value = {};
        if (!conflict.value) error.value = '';
    }

    async function load() {
        if (loading.value || busy.value) return;
        loading.value = true;
        saved.value = false;
        error.value = '';
        errors.value = {};
        try {
            const response = await loadPlatformSettings({ fresh: true });
            if (!disposed) apply(response.data);
        } catch (failure) {
            if (!disposed) error.value = errorMessage(failure);
        } finally {
            loading.value = false;
        }
    }

    async function save() {
        if (!changed.value || busy.value || conflict.value || loading.value) return;
        busy.value = true;
        error.value = '';
        errors.value = {};
        try {
            const response = await savePlatformSettings({ ...values });
            apply(response.data);
            platform.apply(values);
            saved.value = true;
        } catch (failure) {
            errors.value = validationErrors(failure);
            conflict.value = failure?.status === 409 || failure?.response?.status === 409;
            error.value = conflict.value ? t('admin.settings.conflict') : errorMessage(failure);
        } finally {
            busy.value = false;
        }
    }

    onMounted(load);
    onScopeDispose(() => { disposed = true; });
    return { values, groups, changed, registrationChanged, headlineBounds, loaded, loading, busy, conflict, saved, errors, error, save, undo, load };
}
