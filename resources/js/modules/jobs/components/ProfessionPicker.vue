<script setup lang="ts">
import { computed, defineAsyncComponent, nextTick, ref, watch } from 'vue';
import FormClearButton from '@/components/forms/FormClearButton.vue';
import InputActionButton from '@/components/forms/lazyInputActionButton';
import { useFormControl } from '@/components/forms/formContext';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import { professionGroups } from '../utils/professionGroups';
import { jobReferences } from '../utils/jobReferences';

const ProfessionDialog = defineAsyncComponent(() => import('./ProfessionDialog.vue'));
const props = defineProps<{ selected: string[]; categoryIds: string[]; subcategoryIds: string[] }>();
const emit = defineEmits<{
    apply: [ids: string[], names: Record<string, string>];
    resolved: [names: Record<string, string>];
}>();
const language = useLanguageStore();
const { text: t } = language;
const control = useFormControl(props);
const open = ref(false);
const value = computed(() => props.selected.join(','));
const names = ref<Record<string, string>>({});
const retry = ref(0);
const resolving = ref(false);
const failed = ref(false);
const label = computed(() => {
    if (!props.selected.length) return t('candidate.search.select');
    const groups = professionGroups(props.selected, id => names.value[id]);
    if (groups.length > 1) return t('candidate.search.selected', undefined, { count: groups.length });
    return groups[0]?.label ?? t(resolving.value ? 'common.ui.loading' : 'common.reference.unavailable');
});

watch([value, () => language.current, retry], async ([, locale], [, previousLocale], cleanup) => {
    const ids = props.selected;
    const known = previousLocale === locale ? names.value : {};
    names.value = Object.fromEntries(ids.filter(id => known[id]).map(id => [id, known[id]]));
    const missing = ids.filter(id => !names.value[id]);
    resolving.value = Boolean(missing.length);
    failed.value = false;
    if (missing.length) {
        const request = new AbortController();
        cleanup(() => request.abort());
        try {
            const rows = await jobReferences('professions', missing, locale, request.signal);
            if (request.signal.aborted) return;
            for (const row of rows) names.value[String(row.id)] = row.name;
            failed.value = missing.some(id => !names.value[id]);
        } catch {
            if (request.signal.aborted) return;
            failed.value = true;
        }
        resolving.value = false;
    }
    emit('resolved', names.value);
}, { immediate: true });

function apply(ids: string[], labels: Record<string, string>) {
    open.value = false;
    if (control.locked.value) return;
    names.value = labels;
    emit('apply', ids, labels);
    void nextTick(() => document.getElementById(control.id.value)?.dispatchEvent(new Event('change', { bubbles: true })));
}

function clear() {
    apply([], {});
    document.getElementById(control.id.value)?.focus();
}
</script>

<template>
    <div class="ui-row min-w-0 gap-1">
        <UiButton v-bind="control.attributes()" type="button" variant="secondary" icon="lucide:list-filter"
            class="min-w-0 flex-1 whitespace-normal text-start" data-test="profession-picker-open"
            :required="control.required.value || undefined" data-picker-control :value="value" :disabled="control.locked.value" aria-haspopup="dialog"
            :aria-expanded="open" :aria-labelledby="[control.labelId?.value, control.id.value + '-value'].filter(Boolean).join(' ')"
            @click="open = true">
            <span :id="control.id.value + '-value'" class="min-w-0 wrap-anywhere">{{ label }}</span>
        </UiButton>
        <InputActionButton v-if="failed" action="refresh" @click="retry++" />
        <FormClearButton v-if="value && !control.locked.value" @click="clear" />
        <ProfessionDialog v-if="open" :initial="selected" :names="names" :resolving="resolving"
            :category-ids="categoryIds" :subcategory-ids="subcategoryIds" @close="open = false" @apply="apply" />
    </div>
</template>
