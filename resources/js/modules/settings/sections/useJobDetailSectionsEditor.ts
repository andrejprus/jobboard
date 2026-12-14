import { computed, onMounted, onScopeDispose, ref, shallowRef } from 'vue';
import { asApiError } from '@/api/errors';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import type { JobDetailSectionLayout } from '@/types/openapi.generated';
import defaultSections from '../../../../../database/data/pages/job-details.json';
import { loadJobDetailSectionLayout, publishJobDetailSectionLayout } from './api';
import { isJobSection } from './sectionPresentation';

function validLayout(layout: JobDetailSectionLayout) {
    if (!Number.isSafeInteger(layout?.revision) || layout.revision < 0 || !Array.isArray(layout.sections)) return false;
    const remaining = new Set(defaultSections);
    for (const section of layout.sections) {
        if (!isJobSection(section?.key) || !remaining.delete(section.key) || typeof section.visible !== 'boolean') return false;
    }
    return remaining.size === 0;
}

function editableSections(layout: JobDetailSectionLayout) {
    return layout.sections.map(({ key, visible }) => ({ key, visible }));
}

export function useJobDetailSectionsEditor() {
    const { text: t } = useLanguageStore();
    const scope = new AbortController();
    const baseline = shallowRef<JobDetailSectionLayout>();
    const sections = ref<JobDetailSectionLayout['sections']>([]);
    const loading = ref(true);
    const saving = ref(false);
    const published = ref(false);
    const conflict = ref(false);
    const error = ref('');
    const errors = ref<Record<string, string[]>>({});
    const loaded = computed(() => baseline.value !== undefined);
    const changed = computed(() => loaded.value && sections.value.some(({ key, visible }, index) => {
        const saved = baseline.value?.sections[index];
        return !saved || key !== saved.key || visible !== saved.visible;
    }));
    const atDefaults = computed(() => sections.value.length === defaultSections.length
        && sections.value.every((section, index) => section.visible && section.key === defaultSections[index]));

    function show(layout: JobDetailSectionLayout) {
        if (!validLayout(layout)) {
            error.value = t('errors.genericFailure');
            return false;
        }
        baseline.value = layout;
        sections.value = editableSections(layout);
        conflict.value = false;
        return true;
    }

    async function load() {
        loading.value = true;
        error.value = '';
        errors.value = {};
        published.value = false;
        try {
            const response = await loadJobDetailSectionLayout({ signal: scope.signal, fresh: true });
            if (!scope.signal.aborted) show(response.data.data);
        } catch (failure) {
            if (!scope.signal.aborted) error.value = errorMessage(failure);
        } finally {
            loading.value = false;
        }
    }

    async function publish() {
        if (!baseline.value || !changed.value || loading.value || saving.value || conflict.value) return;
        saving.value = true;
        published.value = false;
        error.value = '';
        errors.value = {};
        try {
            const response = await publishJobDetailSectionLayout({
                revision: baseline.value.revision, sections: sections.value,
            }, { signal: scope.signal });
            if (!scope.signal.aborted) published.value = show(response.data.data);
        } catch (failure) {
            if (scope.signal.aborted) return;
            const problem = asApiError(failure);
            errors.value = problem.validation;
            conflict.value = problem.status === 409;
            error.value = conflict.value ? t('admin.settings.conflict') : errorMessage(failure);
        } finally {
            saving.value = false;
        }
    }

    function clearMessages() {
        published.value = false;
        errors.value = {};
        if (!conflict.value) error.value = '';
    }

    function undo() {
        if (saving.value || !baseline.value) return;
        sections.value = editableSections(baseline.value);
        clearMessages();
    }

    function move(index: number, offset: -1 | 1) {
        const target = index + offset;
        const current = sections.value[index];
        const neighbor = sections.value[target];
        if (saving.value || !current || !neighbor) return;
        sections.value[index] = neighbor;
        sections.value[target] = current;
        clearMessages();
    }

    function toggle(index: number, visible: boolean) {
        const section = sections.value[index];
        if (saving.value || !section) return;
        section.visible = visible;
        clearMessages();
    }

    function restore() {
        if (saving.value) return;
        sections.value = defaultSections.map((key) => ({ key, visible: true }));
        clearMessages();
    }

    onMounted(load);
    onScopeDispose(() => scope.abort());

    return { sections, loaded, loading, saving, published, conflict, changed, error, errors, load, publish, move, toggle, restore, atDefaults, undo };
}
