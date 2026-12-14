<script setup lang="ts">
import { computed, nextTick, ref, useTemplateRef } from 'vue';
import FormCombobox from '@/components/forms/FormCombobox.vue';
import FormError from '@/components/forms/FormError.vue';
import InputSelections from '@/components/forms/InputSelections.vue';
import { useOptionSearch } from '@/components/forms/useOptionSearch';
import { listProfileEntries } from '@/modules/candidate-profile/api';
import { useLanguageStore } from '@/stores/language';
import type { CandidateProfileEvidence } from '@/types/openapi.generated';

type EvidenceKind = CandidateProfileEvidence['type'];
type Choice = { value: number; label: string };
const props = defineProps<{
    kind: EvidenceKind;
    selected: CandidateProfileEvidence[];
    id: string;
    multiple?: boolean;
    busy?: boolean;
}>();
const model = defineModel<number | number[] | null>();
const language = useLanguageStore();
const { text: t } = language;
const selector = useTemplateRef<InstanceType<typeof FormCombobox>>('selector');
const focused = ref(false);
const term = ref('');
const added = ref<Record<number, string>>({});
const { rows: results, loading: pending, failed: error, loadMore } = useOptionSearch<Choice>(
    [focused, term, () => language.current, () => props.kind],
    () => {
        if (!focused.value) return;
        const type = props.kind;
        const q = term.value.trim() || undefined;
        return {
            delay: term.value ? 250 : 0,
            async fetch(signal, page) {
                const result = await listProfileEntries({ params: { type, q, page }, signal });
                const items = result.data.flatMap(({ id, details }) => {
                    const title = type === 'certificate' && 'name' in details ? details.name : 'title' in details ? details.title : undefined;
                    return typeof title === 'string' ? [{ value: id, label: title }] : [];
                });
                return { items, last: result.meta.last_page };
            },
        };
    },
);
const ids = computed(() => Array.isArray(model.value) ? model.value : model.value == null ? [] : [model.value]);
const selectedIds = computed(() => new Set(ids.value));
const titles = computed(() => new Map(props.selected.filter(({ type }) => type === props.kind).map(({ id, title }) => [id, title])));
const selections = computed(() => ids.value.map((value) => ({
    value,
    label: added.value[value] ?? titles.value.get(value)
        ?? language.text('common.reference.unavailable'),
})));
const available = computed(() => results.value.filter(({ value }) => !selectedIds.value.has(value)));
const singleSelected = computed(() => !props.multiple && ids.value.length > 0);

function choose(choice: Choice) {
    added.value[choice.value] = choice.label;
    model.value = props.multiple ? [...ids.value, choice.value] : choice.value;
}

async function remove({ value: id }: Choice) {
    model.value = props.multiple ? ids.value.filter((value) => value !== id) : null;
    await nextTick();
    selector.value?.focus(false);
}
</script>

<template>
    <div class="form-stack">
        <FormCombobox icon="portfolio" ref="selector" :id="id" :options="available" maxlength="150" :disabled="busy || singleSelected" :filter="false" aria-autocomplete="list"
            :options-loading="pending" :aria-describedby="error ? `${id}-lookup-error` : undefined"
            :placeholder="t('candidate.records.fields.searchEvidence')" reset-on-select
            @open="focused = true" @close="focused = false" @search="term = $event" @more="loadMore" @select="choose">
            <template #empty>
                <span v-if="pending">{{ t('common.ui.loading') }}</span>
                <span v-else-if="!error">{{ t('components.ui.no-matching-options') }}</span>
            </template>
        </FormCombobox>
        <FormError v-if="error" :id="`${id}-lookup-error`" :messages="t('common.reference.unavailable')" />
        <InputSelections :items="selections" :label="t('candidate.records.supportingEvidence')" :locked="busy" @remove="remove" />
    </div>
</template>
