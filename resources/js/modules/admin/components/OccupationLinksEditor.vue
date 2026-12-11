<script setup lang="ts">
import UiCard from '@/components/ui/UiCard.vue';
import UiForm from '@/components/forms/UiForm.vue';
import { computed, ref, shallowRef, watch } from 'vue';
import { FormField, FormMultiSelect, FormSelect } from '@/components/forms';
import UiButton from '@/components/ui/UiButton.vue';
import { searchDebounceMs } from '@/composables/searchDebounce';
import type { OccupationLinkKind } from '@/generated/enums';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import type { AdminOccupationLinksResponse } from '@/types/openapi.generated';
import { listReferenceEntries } from '../api';
import { loadOccupationLinks, saveOccupationLinks } from '../api/occupationLinks';

const props = defineProps<{ profession: number }>();
const language = useLanguageStore();
const { text: t } = language;
const kinds = [
    { value: 'category', label: 'admin.references.occupationLinks.categories', catalogs: ['categories', 'subcategories'] },
    { value: 'essential_skill', label: 'admin.references.occupationLinks.essential', catalogs: ['skills'] },
    { value: 'optional_skill', label: 'admin.references.occupationLinks.optional', catalogs: ['skills'] },
    { value: 'certification', label: 'admin.references.kinds.certifications', catalogs: ['certifications'] },
    { value: 'industry', label: 'admin.references.kinds.industries', catalogs: ['industries'] },
] as const satisfies readonly { value: OccupationLinkKind; label: string; catalogs: readonly string[] }[];
const kind = ref<string>(kinds[0].value);
const type = computed(() => kinds.find(({ value }) => value === kind.value) ?? kinds[0]);
const enabled = ref(false);
const revision = ref('');
const original = shallowRef<number[]>([]);
const selected = ref<number[]>([]);
const query = ref('');
const revisionRequest = ref(0);
const loading = ref(false);
const searching = ref(false);
const saving = ref(false);
const saved = ref(false);
const failure = ref('');
const lookupFailed = ref(false);
type Choice = { value: number; label: string };
const known = shallowRef<Choice[]>([]);
const results = shallowRef<Choice[]>([]);
const dirty = computed(() => selected.value.length !== original.value.length || selected.value.some((id) => !original.value.includes(id)));
const choices = computed(() => Array.from(new Map([...results.value, ...known.value.filter(({ value }) => selected.value.includes(value))]
    .map((item) => [item.value, item])).values()));

function display(name: string, parent: string | null | undefined) {
    return parent ? `${name} · ${parent}` : name;
}

function apply(response: AdminOccupationLinksResponse['data']) {
    revision.value = response.revision;
    original.value = response.entries.map(({ id }) => id);
    selected.value = [...original.value];
    known.value = response.entries.map(({ id, name, parent_name }) => ({ value: id, label: display(name, parent_name) }));
}

watch([() => props.profession, type, enabled, revisionRequest], async ([profession, relation, open], _, onCleanup) => {
    const request = new AbortController();
    onCleanup(() => request.abort());
    revision.value = '';
    failure.value = '';
    saved.value = false;
    selected.value = [];
    original.value = [];
    known.value = [];
    query.value = '';
    if (!open) return;
    loading.value = true;
    try {
        const { data } = await loadOccupationLinks(profession, relation.value, { signal: request.signal });
        if (!request.signal.aborted) apply(data);
    } catch (reason) {
        if (!request.signal.aborted) failure.value = errorMessage(reason);
    } finally {
        if (!request.signal.aborted) loading.value = false;
    }
});

watch([type, query, enabled, () => language.current, revisionRequest], ([relation, text, open, locale], _, onCleanup) => {
    results.value = [];
    lookupFailed.value = false;
    if (!open) return;
    const request = new AbortController();
    searching.value = true;
    const timer = setTimeout(async () => {
        try {
            const groups = await Promise.all(relation.catalogs.map((catalog) => listReferenceEntries(catalog, {
                params: { q: text.trim() || undefined, per_page: 15 }, signal: request.signal,
            })));
            if (!request.signal.aborted) results.value = groups.flatMap(({ data }) => data.flatMap((row) =>
                row.active && row.registry_id !== null
                    ? [{ value: row.registry_id, label: display(String(row.labels[locale] ?? row.name), row.parent_name) }] : []));
        } catch {
            if (!request.signal.aborted) lookupFailed.value = true;
        } finally {
            if (!request.signal.aborted) searching.value = false;
        }
    }, text ? searchDebounceMs : 0);
    onCleanup(() => { clearTimeout(timer); request.abort(); });
});

function choose(incoming: unknown[]) {
    const values = incoming.filter((value): value is number => typeof value === 'number');
    known.value = Array.from(new Map([...known.value, ...choices.value.filter(({ value }) => values.includes(value))]
        .map((item) => [item.value, item])).values());
    selected.value = values;
    saved.value = false;
}

async function save() {
    const profession = props.profession;
    const relation = type.value;
    saving.value = true;
    failure.value = '';
    try {
        const { data } = await saveOccupationLinks(profession, relation.value, { revision: revision.value, reference_ids: selected.value });
        if (props.profession !== profession || type.value !== relation) return;
        apply(data);
        saved.value = true;
    } catch (reason) {
        if (props.profession === profession && type.value === relation) failure.value = errorMessage(reason);
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <UiCard variant="surface" class="space-y-4 p-5">
        <UiButton icon="link" type="button" variant="secondary" :aria-expanded="enabled" :disabled="saving || dirty" @click="enabled = !enabled">
            {{ t('admin.references.occupationLinks.title') }}
        </UiButton>
        <UiForm validation-route="audience.admin.references.professions.links.update" v-if="enabled" class="grid gap-3" @submit="save">
            <FormField icon="category" id="occupation-link-kind" :label="t('admin.references.occupationLinks.kind')" :disabled="saving || dirty">
                <FormSelect v-model="kind" :options="kinds.map(({ value, label }) => ({ value, label: t(label) }))" :clearable="false" />
            </FormField>
            <p v-if="loading" role="status">{{ t('components.loading') }}</p>
            <FormField icon="link" v-if="revision" id="occupation-link-targets" :label="t('admin.references.occupationLinks.targets')" :disabled="saving">
                <FormMultiSelect :model-value="selected" :options="choices" :filter="false" :options-loading="searching"
                    maxlength="100" aria-autocomplete="list" @search="query = $event" @update:model-value="choose">
                    <template #option="{ option }">{{ option.label }}</template>
                </FormMultiSelect>
            </FormField>
            <p v-if="lookupFailed" role="alert" class="text-danger">{{ t('common.reference.unavailable') }}</p>
            <p v-if="failure" role="alert" class="text-danger">{{ failure }}</p>
            <p v-if="saved" role="status">{{ t('admin.references.occupationLinks.saved') }}</p>
            <div class="flex flex-wrap gap-2">
                <UiButton icon="save" v-if="revision" type="submit" :disabled="!dirty || saving" :loading="saving">{{ t('admin.references.occupationLinks.save') }}</UiButton>
                <UiButton icon="close" v-if="dirty" type="button" variant="secondary" :disabled="saving" @click="choose(original)">{{ t('editor.cancel') }}</UiButton>
                <UiButton icon="refresh" v-if="failure || lookupFailed" type="button" variant="secondary" :disabled="dirty || saving" @click="revisionRequest++">{{ t('common.retry') }}</UiButton>
            </div>
        </UiForm>
    </UiCard>
</template>
