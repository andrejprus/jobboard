<script setup lang="ts">
import UiCard from '@/components/ui/UiCard.vue';
import UiForm from '@/components/forms/UiForm.vue';
import { computed, ref, shallowRef, watch } from 'vue';
import { FormField, FormMultiSelect, FormSelect } from '@/components/forms';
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
    response, loading, readError, search: query, searching, results, lookupFailed, saving, saveLinks, reload,
} = useOccupationLinks(() => props.profession, type, enabled);
const saved = ref(false);
const writeError = ref('');
const failure = computed(() => writeError.value || (readError.value ? errorMessage(readError.value) : ''));
const errors = ref<Record<string, string[]>>({});
const validation = useFieldValidation(errors);
type Choice = { value: number; label: string; labels?: Record<string, unknown>; parent?: string | null };
const known = shallowRef<Choice[]>([]);
const matches = computed<Choice[]>(() => (results.value ?? []).flatMap((row) =>
    row.active && row.registry_id !== null && row.registry_id !== props.profession && (type.value.value !== 'category' || row.registry_id !== props.parentId)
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
const locked = computed(() => props.disabled || saving.value);
watch(() => saving.value || dirty.value, (value) => emit('locked', value));

function display(name: string, parent: string | null | undefined) {
    return parent ? `${name} · ${parent}` : name;
}

function apply(response: AdminOccupationLinksResponse['data']) {
    revision.value = response.revision;
    original.value = response.entries.map(({ id }) => id);
    selected.value = [...original.value];
    known.value = response.entries.map(({ id, name, parent_name }) => ({ value: id, label: display(name, parent_name) }));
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
        <UiForm validation-route="audience.admin.references.professions.links.update" v-if="enabled" class="grid gap-3"
            :validation-route-params="{ profession, linkKind: type.value }" :validation-values="input" @submit="save">
            <FormField icon="category" id="occupation-link-kind" name="linkKind" :label="t('admin.references.occupationLinks.kind')" :disabled="locked || dirty">
                <FormSelect v-model="kind" :options="available.map(({ value, label }) => ({ value, label: t(label) }))" :clearable="false" />
            </FormField>
            <p v-if="loading" role="status">{{ t('components.loading') }}</p>
            <FormField icon="link" v-if="revision" id="occupation-link-targets" name="reference_ids" :label="t('admin.references.occupationLinks.targets')"
                :error="validation.messages('reference_ids')" :disabled="locked">
                <FormMultiSelect :model-value="selected" :options="choices" :filter="false" :options-loading="searching"
                    maxlength="100" aria-autocomplete="list" @search="query = $event" @update:model-value="choose">
                    <template #option="{ option }"><span class="wrap-anywhere">{{ option.label }}</span></template>
                </FormMultiSelect>
            </FormField>
            <p v-if="lookupFailed" role="alert" class="text-danger">{{ t('common.reference.unavailable') }}</p>
            <p v-if="failure" role="alert" class="text-danger">{{ failure }}</p>
            <p v-if="saved" role="status">{{ t('admin.references.occupationLinks.saved') }}</p>
            <div class="flex flex-wrap gap-2">
                <UiButton icon="save" v-if="revision" type="submit" :disabled="!dirty || locked" :loading="saving">{{ t('admin.references.occupationLinks.save') }}</UiButton>
                <UiButton icon="close" v-if="dirty" type="button" variant="secondary" :disabled="locked" @click="choose(original)">{{ t('editor.cancel') }}</UiButton>
                <UiButton icon="refresh" v-if="failure || lookupFailed" type="button" variant="secondary" :disabled="dirty || locked" @click="retry">{{ t('common.retry') }}</UiButton>
            </div>
        </UiForm>
    </UiCard>
</template>
