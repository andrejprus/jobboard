<script setup lang="ts">
import UiIcon from '@/components/icons/UiIcon.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiForm from '@/components/forms/UiForm.vue';
import { computed, ref, shallowRef, watch } from 'vue';
import { FormField, FormMultiSelect, FormSelect } from '@/components/forms';
import OccupationPicker from '@/components/forms/OccupationPicker.vue';
import { useOccupationLabels, type Level, type OccupationSelection } from '@/components/forms/occupationSelection';
import { useFieldValidation, validationErrors } from '@/components/forms/validationErrors';
import UiButton from '@/components/ui/UiButton.vue';
import type { OccupationLinkKind } from '@/generated/enums';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import type { AdminOccupationLinksResponse } from '@/types/openapi.generated';
import { useOccupationLinks } from '../api/occupationLinks';

const props = defineProps<{ profession: number; lpk?: boolean; parentId?: number | null; disabled?: boolean }>();
const emit = defineEmits<{ locked: [value: boolean] }>();
const language = useLanguageStore();
const { text: t } = language;
const kinds = [
    { value: 'category', label: 'admin.references.occupationLinks.categories', catalogs: ['categories', 'subcategories'] },
    { value: 'essential_skill', label: 'admin.references.occupationLinks.essential', catalogs: ['skills'] },
    { value: 'optional_skill', label: 'admin.references.occupationLinks.optional', catalogs: ['skills'] },
    { value: 'certification', label: 'admin.references.kinds.certifications', catalogs: ['certifications'] },
    { value: 'related', label: 'jobs.discovery.relatedOccupations', catalogs: ['professions'] },
    { value: 'industry', label: 'admin.references.kinds.industries', catalogs: ['industries'] },
] as const satisfies readonly { value: OccupationLinkKind; label: string; catalogs: readonly string[] }[];
const available = computed(() => kinds.filter(({ value }) => !props.lpk || value !== 'category'));
const kind = ref<string>(available.value[0].value);
const type = computed(() => available.value.find(({ value }) => value === kind.value) ?? available.value[0]);
const enabled = ref(false);
const revision = ref('');
const original = shallowRef<number[]>([]);
const selected = ref<number[]>([]);
const {
    response, loading, readError, search: query, searching, results, lookupFailed, retryLookup, hasMore, loadMore, saving, saveLinks, reload,
} = useOccupationLinks(() => props.profession, type, enabled);
const saved = ref(false);
const writeError = ref('');
const failure = computed(() => writeError.value || (readError.value ? errorMessage(readError.value) : ''));
const errors = ref<Record<string, string[]>>({});
const validation = useFieldValidation(errors);
type Choice = { value: number; label: string; labels?: Record<string, unknown>; parent?: string | null; kind?: string; nativeId?: number };
const known = shallowRef<Choice[]>([]);
const matches = computed<Choice[]>(() => (results.value ?? []).flatMap((row) =>
    row.active && row.registry_id !== null && row.registry_id !== props.profession
        ? [{ value: row.registry_id, label: display(row.name, row.parent_name), labels: row.labels, parent: row.parent_name }] : []));
const dirty = computed(() => selected.value.length !== original.value.length || selected.value.some((id) => !original.value.includes(id)));
const choices = computed(() => {
    const items = [...known.value.filter(({ value }) => selected.value.includes(value)), ...matches.value];
    return Array.from(new Map(items.map((item) => {
        const name = item.labels?.[language.current];
        return [item.value, typeof name === 'string' ? { ...item, label: display(name, item.parent) } : item];
    })).values());
});
const input = computed(() => ({ revision: revision.value, reference_ids: selected.value }));
// Saved links are localized by the admin endpoint. Only new choices have a native
// public ID, which allows their names to follow a locale switch before saving.
const draftIds = (kind: Level) => choices.value.flatMap(item => item.kind === kind && item.nativeId ? [String(item.nativeId)] : []);
const draft = useOccupationLabels({}, () => ({ categories: draftIds('categories'), subcategories: draftIds('subcategories') }));
const branches = computed(() => ({
    category: choices.value.filter(item => item.kind === 'categories').map(item => item.value),
    subcategory: choices.value.filter(item => item.kind === 'subcategories').map(item => item.value),
    labels: Object.fromEntries(choices.value.map(item => {
        const kind = item.kind === 'categories' ? 'categories' : 'subcategories';
        return [item.value, draft.known[kind].get(String(item.nativeId))?.name ?? item.label];
    })),
}));
const locked = computed(() => props.disabled || saving.value);
watch(() => saving.value || dirty.value, (value) => emit('locked', value));

function display(name: string, parent: string | null | undefined) {
    return parent ? `${name} · ${parent}` : name;
}

function apply(response: AdminOccupationLinksResponse['data']) {
    revision.value = response.revision;
    original.value = response.entries.map(({ id }) => id);
    selected.value = [...original.value];
    known.value = response.entries.map(({ id, name, parent_name, kind }) => ({ value: id, label: display(name, parent_name), kind }));
}

watch([() => props.profession, type, enabled], () => {
    revision.value = '';
    writeError.value = '';
    errors.value = {};
    saved.value = false;
    selected.value = [];
    original.value = [];
    known.value = [];
    query.value = '';
}, { flush: 'sync' });

watch(response, (data) => {
    if (!data) return;
    if (!dirty.value && !saving.value) return apply(data);
    // Keep the draft and its original revision when the language changes.
    const names = new Map(data.entries.map(({ id, name, parent_name }) => [id, display(name, parent_name)]));
    known.value = known.value.map((item) => ({ ...item, label: names.get(item.value) ?? item.label }));
});

function chooseBranches({ categories, subcategories, labels, entries }: OccupationSelection) {
    if (locked.value) return;
    const values = [...categories, ...subcategories];
    const previous = new Map(known.value.map(item => [item.value, item]));
    const added = values.filter(key => !original.value.includes(Number(key))).map(key => {
        const kind = categories.includes(key) ? 'categories' : 'subcategories';
        const entry = entries?.[key];
        if (entry) draft.remember(kind, [entry]);
        return { value: Number(key), label: labels[key], kind, nativeId: entry?.id ?? previous.get(Number(key))?.nativeId };
    });
    known.value = [...known.value.filter(item => original.value.includes(item.value)), ...added];
    choose(values.map(Number));
}

function choose(incoming: unknown[]) {
    if (locked.value) return;
    const values = incoming.filter((value): value is number => typeof value === 'number');
    known.value = Array.from(new Map([...known.value, ...choices.value.filter(({ value }) => values.includes(value))]
        .map((item) => [item.value, item])).values());
    selected.value = values;
    if (Object.keys(errors.value).length) writeError.value = '';
    errors.value = {};
    saved.value = false;
}

function retry() {
    writeError.value = '';
    errors.value = {};
    if (draft.failed.value) draft.retry.value++;
    reload();
}

async function save() {
    if (locked.value || !dirty.value || !revision.value) return;
    const profession = props.profession;
    const relation = type.value;
    writeError.value = '';
    try {
        const { data } = await saveLinks(input.value);
        if (props.profession !== profession || type.value !== relation) return;
        apply(data);
        saved.value = true;
    } catch (reason) {
        if (props.profession === profession && type.value === relation) {
            errors.value = validationErrors(reason);
            writeError.value = errorMessage(reason);
        }
    }
}
</script>

<template>
    <UiCard variant="surface" class="space-y-4 p-5">
        <UiButton icon="link" type="button" variant="secondary" :aria-expanded="enabled" :disabled="locked || dirty" @click="enabled = !enabled">
            {{ t('admin.references.occupationLinks.title') }}
        </UiButton>
        <UiForm validation-route="audience.admin.references.professions.links.update" v-if="enabled" class="ui-editor-form"
            :validation-route-params="{ profession, linkKind: type.value }" :validation-values="input" @submit="save">
            <FormField icon="category" id="occupation-link-kind" name="linkKind" :label="t('admin.references.occupationLinks.kind')" :disabled="locked || dirty">
                <FormSelect v-model="kind" :options="available.map(({ value, label }) => ({ value, label: t(label) }))" :clearable="false" />
            </FormField>
            <UiLoadingState v-if="loading" :layout="revision ? 'inline' : 'form'" :count="1" />
            <FormField icon="link" v-if="revision" id="occupation-link-targets" name="reference_ids" :label="t('admin.references.occupationLinks.targets')"
                :error="validation.messages('reference_ids')" :disabled="locked">
                <OccupationPicker v-if="type.value === 'category'" registry multiple :limit="300" :exclude-registry-id="parentId"
                    v-bind="branches" @apply="chooseBranches" />
                <FormMultiSelect v-else :model-value="selected" :options="choices" :filter="false" :options-loading="searching"
                    :options-failed="lookupFailed" :has-more="hasMore" @more="loadMore" @retry="retryLookup"
                    maxlength="100" aria-autocomplete="list" @search="query = $event" @update:model-value="choose">
                    <template #option="{ option }"><UiIcon name="link" size="inline" decorative /><span class="wrap-anywhere">{{ option.label }}</span></template>
                </FormMultiSelect>
            </FormField>
            <p v-if="draft.failed.value" role="alert" class="text-danger">{{ t('common.reference.unavailable') }}</p>
            <p v-if="failure" role="alert" class="text-danger">{{ failure }}</p>
            <p v-if="saved" role="status">{{ t('admin.references.occupationLinks.saved') }}</p>
            <UiRegion v-if="revision || failure || draft.failed.value" class="ui-editor-actions">
                <UiButton icon="save" v-if="revision" type="submit" :disabled="!dirty || locked" :loading="saving">{{ t('admin.references.occupationLinks.save') }}</UiButton>
                <UiButton icon="close" v-if="dirty" type="button" variant="secondary" :disabled="locked" @click="choose(original)">{{ t('editor.cancel') }}</UiButton>
                <UiButton icon="refresh" v-if="failure || draft.failed.value" type="button" variant="secondary"
                    :disabled="locked || (dirty && !draft.failed.value)" @click="retry">{{ t('common.retry') }}</UiButton>
            </UiRegion>
        </UiForm>
    </UiCard>
</template>
