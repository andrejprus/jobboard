<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import FormCombobox from '@/components/forms/FormCombobox.vue';
import FormError from '@/components/forms/FormError.vue';
import InputSelections from '@/components/forms/InputSelections.vue';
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
const { text: t } = useLanguageStore();
const language = useLanguageStore();
const selector = ref<InstanceType<typeof FormCombobox> | null>(null);
const focused = ref(false);
const term = ref('');
const results = ref<Choice[]>([]);
const added = ref<Record<number, string>>({});
const pending = ref(false);
const error = ref(false);
const ids = computed(() => Array.isArray(model.value) ? model.value : model.value == null ? [] : [model.value]);
const selections = computed(() => ids.value.map((value) => ({
    value,
    label: added.value[value] ?? props.selected.find((option) => option.type === props.kind && option.id === value)?.title ?? String(value),
})));
const available = computed(() => results.value.filter(({ value }) => !ids.value.includes(value)));
const limit = computed(() => ids.value.length >= (props.multiple ? 20 : 1));

watch([focused, term, () => language.current], ([open, q], _, onCleanup) => {
    if (!open) return;
    const request = new AbortController();
    pending.value = true;
    error.value = false;
    results.value = [];
    const delay = setTimeout(async () => {
        try {
            const page = await listProfileEntries({ params: { type: props.kind, q: q.trim() || undefined }, signal: request.signal });
            if (request.signal.aborted) return;
            results.value = page.data.flatMap(({ id, details }) => {
                const title = props.kind === 'certificate' && 'name' in details ? details.name : 'title' in details ? details.title : undefined;
                return typeof title === 'string' ? [{ value: id, label: title }] : [];
            });
        } catch {
            if (!request.signal.aborted) error.value = true;
        } finally {
            if (!request.signal.aborted) pending.value = false;
        }
    }, q ? 250 : 0);
    onCleanup(() => {
        clearTimeout(delay);
        request.abort();
    });
});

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
        <FormCombobox icon="portfolio" ref="selector" :id="id" :options="available" maxlength="150" :disabled="busy || limit" :filter="false" aria-autocomplete="list"
            :aria-busy="pending || undefined" :aria-describedby="error ? `${id}-lookup-error` : undefined"
            :placeholder="t('candidate.records.fields.searchEvidence')" reset-on-select
            @open="focused = true" @search="term = $event" @select="choose">
            <template #empty>
                <span v-if="pending">{{ t('common.ui.loading') }}</span>
                <span v-else-if="!error">{{ t('components.ui.no-matching-options') }}</span>
            </template>
        </FormCombobox>
        <FormError v-if="error" :id="`${id}-lookup-error`" :messages="t('common.reference.unavailable')" />
        <InputSelections :items="selections" :label="t('candidate.records.supportingEvidence')" :locked="busy" @remove="remove" />
    </div>
</template>
