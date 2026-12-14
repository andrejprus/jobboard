<script setup>
import { fieldIcon } from '@/components/forms/fieldIcons';
import { defineAsyncComponent, computed, ref, watch } from 'vue';
import FormAutocomplete from '@/components/forms/FormAutocomplete.vue';
import { useProfessionalSuggestions } from '@/components/forms/useProfessionalSuggestions';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormDatePicker from '@/components/forms/FormDatePicker.vue';
import FormEmailInput from '@/components/forms/FormEmailInput.vue';
import FormField from '@/components/forms/FormField.vue';
import FormFileUpload from '@/components/forms/FormFileUpload.vue';
import FormImageUpload from '@/components/forms/FormImageUpload.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormLanguageSelect from '@/components/forms/FormLanguageSelect.vue';
import FormLocationSelect from '@/components/forms/FormLocationSelect.vue';
import FormMultiSelect from '@/components/forms/FormMultiSelect.vue';
import FormNumberInput from '@/components/forms/FormNumberInput.vue';
import FormPhoneInput from '@/components/forms/FormPhoneInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import FormSkillsSelect from '@/components/forms/FormSkillsSelect.vue';
import FormTagInput from '@/components/forms/FormTagInput.vue';
import FormTextList from '@/components/forms/FormTextList.vue';
import FormReferenceLookup from '@/components/forms/FormReferenceLookup.vue';
import OccupationPicker from '@/components/forms/OccupationPicker.vue';
import { useOccupationSelection } from '@/components/forms/useOccupationSelection';
import { fetchReferenceOptions } from '@/components/forms/formCatalog';
import { richTextPlain } from '@/components/forms/richTextContent';
import { useLanguageStore } from '@/stores/language';
import { useReferenceName } from '@/components/forms/referenceNames';
import ProfileEvidenceSelect from './ProfileEvidenceSelect.vue';

const FormRichTextEditor = defineAsyncComponent(() => import('@/components/forms/FormRichTextEditor.vue'));
const FormCopyAction = defineAsyncComponent(() => import('@/components/forms/FormCopyAction.vue'));

const props = defineProps({
    fields: { type: Array, required: true },
    errors: { type: Object, default: () => ({}) },
    skills: { type: Array, default: () => [] },
    evidence: { type: Array, default: () => [] },
    busy: Boolean,
    identity: Boolean,
    namePrefix: { type: String, default: '' },
});
const emit = defineEmits(['image-ready']);
const model = defineModel({ type: Object, default: () => ({}) });
const occupation = useOccupationSelection(model);
const { forField } = useProfessionalSuggestions({ profession: () => occupation.parent('specialization_id') });
function textOptions(field) {
    if (field.type !== 'text') return;
    const source = forField(field.suggestionKey ?? field.key);
    if (source) return { ...source, maxSuggestionLength: field.maxSuggestionLength };
}
const remote = (field) => ['categories', 'subcategories', 'professions', 'positions'].includes(field.catalog);
const languageStore = useLanguageStore();
const languageName = useReferenceName('language');
const lookups = ref({});
const fetching = ref(new Set());
const lookupErrors = ref({});
const skillCache = ref({});
const skillsById = computed(() => new Map(props.skills.map((skill) => [skill.id, skill])));

const shown = computed(() => props.fields.filter((field) => {
    if (field.key === 'specialization_id') return Boolean(model.value.profession_code && occupation.parent(field.key));
    if (field.key === 'position_code' && model.value.profession_code && !model.value.position_code) return false;
    return !field.hiddenWhen || !model.value[field.hiddenWhen];
}));
const interfaceLanguages = computed(() => (languageStore.languages ?? []).map(({ code, name }) => ({ value: code, label: name })));
const location = computed(() => ({ country: model.value.country_code ?? null, region: model.value.region_id ?? null, city: model.value.city_id ?? null }));

function set(key, value) {
    const field = props.fields.find((item) => item.key === key);
    const next = { ...model.value, [key]: value };
    if (field?.type === 'checkbox' && value) {
        const dependent = props.fields.find((item) => item.hiddenWhen === key);
        if (dependent) next[dependent.key] = null;
    }
    model.value = next;
}

function setLocation(value) {
    model.value = { ...model.value, country_code: value.country, region_id: value.region, city_id: value.city };
}

function setNarrative(key, document) {
    model.value = { ...model.value, [key]: richTextPlain(document), [`${key}_document`]: document };
}

const actionSlot = (field) => field.copyFirst ? 'before-actions' : 'actions';

function referenced(field) {
    if (field.type === 'managed-language') return interfaceLanguages.value;
    if (field.catalog) return lookups.value[field.catalog];
    return field.options;
}

function choices(field) {
    const source = referenced(field) ?? [];
    const options = source.map((option) => ({
        ...option,
        value: field.mapValue ? field.mapValue(option.value) : option.value,
        label: option.labelKey ? languageStore.text(option.labelKey) : option.label,
    }));
    const current = model.value[field.key];
    if (field.allowLegacy || field.type === 'managed-language') {
        const values = Array.isArray(current) ? current : [current];
        const legacy = values.filter((value) => value != null && value !== '' && !options.some((item) => String(item.value) === String(value)));
        const language = field.type === 'managed-language' || field.catalog === 'languages';
        const fallback = languageStore.text(fetching.value.has(field.catalog) ? 'common.ui.loading' : 'common.reference.unavailable');
        return [...options, ...legacy.map((value) => ({
            value, label: language ? languageName(value) : fallback, disabled: !Array.isArray(current),
        }))];
    }

    return options;
}

function selectedSkills(field) {
    const ids = field.type === 'skill' ? [model.value[field.key]].filter(Boolean) : model.value[field.key] ?? [];
    return ids.map((id) => skillCache.value[id] ?? skillsById.value.get(id)
        ?? { id, name: languageStore.text('common.reference.unavailable') });
}

function setSkills(field, value) {
    for (const skill of value) skillCache.value[skill.id] = skill;
    set(field.key, field.type === 'skill' ? (value[0]?.id ?? null) : value.map((skill) => skill.id));
}

async function getOptions(key, load, signal) {
    try {
        const options = await load();
        if (!signal.aborted) lookups.value[key] = options;
    } catch {
        if (!signal.aborted) lookupErrors.value[key] = true;
    } finally {
        if (!signal.aborted) fetching.value.delete(key);
    }
}

watch(() => [props.fields, languageStore.current], ([fields, locale], _, onCleanup) => {
    const sources = new Map(fields.filter((field) => field.catalog && !remote(field)).map((field) => [field.catalog, field]));
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    lookupErrors.value = {};
    fetching.value = new Set(sources.keys());
    for (const [key, field] of sources) {
        void getOptions(key, () => fetchReferenceOptions(key, { locale, valueKey: field.valueKey, signal: controller.signal }), controller.signal);
    }
}, { immediate: true });

function issue(field) {
    if (field.type === 'location') return ['country_code', 'region_id', 'city_id'].flatMap((key) => props.errors[key] ?? []);
    if (field.type === 'rich-text') return props.errors[`${field.key}_document`] ?? props.errors[field.key];
    const errors = props.errors[field.key] ?? Object.entries(props.errors).filter(([key]) => key.startsWith(`${field.key}.`)).flatMap(([, errors]) => errors);
    if (errors.length) return errors;
    if (lookupErrors.value[field.catalog]) return languageStore.text('common.reference.unavailable');
    return undefined;
}
</script>

<template>
    <div class="ui-editor-grid">
        <FormField v-for="field in shown" :key="field.key" :id="`candidate-${namePrefix || (identity ? 'profile' : 'entry')}-${field.key}`"
            :label="field.type === 'checkbox' ? undefined : (field.labelKey ? languageStore.text(field.labelKey) : field.label)" :name="namePrefix + field.key"
            :description="field.descriptionKey ? languageStore.text(field.descriptionKey, undefined, { domain: field.domain, limit: field.maxlength }) : field.description"
            :error="issue(field)" :required="field.required && !(field.type === 'language' && model.language && !model.language_code)" :disabled="busy"
            :action-appearance="field"
            :class="{ 'ui-editor-wide': ['rich-text', 'text-list', 'skills', 'location', 'image', 'file', 'tags'].includes(field.type) }">
            <component :is="field.type === 'number' ? FormNumberInput : textOptions(field) ? FormAutocomplete : FormInput" v-bind="textOptions(field)" v-if="['text', 'url', 'number'].includes(field.type)" :model-value="model[field.key]"
                :type="field.type" :maxlength="field.maxlength" :autocomplete="field.autocomplete" :clearable="field.clearable ?? true"
                :min="field.min" :max="field.max" @update:model-value="set(field.key, $event)">
                <template v-if="field.copyable && model[field.key] != null && model[field.key] !== ''" #[actionSlot(field)]="{ locked }">
                    <FormCopyAction :value="model[field.key]" :disabled="locked" />
                </template>
            </component>
            <FormRichTextEditor v-else-if="field.type === 'rich-text'" format="json"
                :clearable="field.clearable ?? true"
                :model-value="model[`${field.key}_document`] ?? model[field.key] ?? ''"
                @update:model-value="setNarrative(field.key, $event)" />
            <FormTextList v-else-if="field.type === 'text-list'" :model-value="model[field.key] ?? []"
                @update:model-value="set(field.key, $event)" />
            <FormEmailInput v-else-if="field.type === 'email'" :model-value="model[field.key]" :maxlength="field.maxlength" :autocomplete="field.autocomplete"
                @update:model-value="set(field.key, $event)" />
            <FormPhoneInput v-else-if="field.type === 'phone'" :model-value="model[field.key]"
                maxlength="30" :autocomplete="field.autocomplete" @update:model-value="set(field.key, $event)" />
            <FormDatePicker v-else-if="field.type === 'date'" :model-value="model[field.key]" :min="field.minFrom ? model[field.minFrom] : undefined"
                @update:model-value="set(field.key, $event)" />
            <FormCheckbox :icon="fieldIcon(field.key)" v-else-if="field.type === 'checkbox'" :model-value="Boolean(model[field.key])"
                :label="field.labelKey ? languageStore.text(field.labelKey) : field.label"
                @update:model-value="set(field.key, $event)" />
            <OccupationPicker v-else-if="field.catalog === 'categories' || field.catalog === 'subcategories'" v-bind="occupation.picker(field.key)" />
            <FormReferenceLookup v-else-if="remote(field) && field.type === 'reference-multi'" :kind="field.catalog" multiple
                :value-key="field.valueKey" :preserve-legacy="field.allowLegacy" :model-value="model[field.key] ?? []"
                :exclude="model.profession_code ? [model.profession_code] : []" @update:model-value="set(field.key, $event)" />
            <FormReferenceLookup v-else-if="remote(field)" :kind="field.catalog"
                :value-key="field.valueKey" :preserve-legacy="field.allowLegacy" :model-value="model[field.key] ?? ''"
                :parent-id="occupation.parent(field.key)" @resolved="occupation.resolved(field.key, $event)"
                @selection="occupation.select(field.key, $event)" />
            <FormSelect searchable v-else-if="['choices', 'reference', 'managed-language'].includes(field.type)"
                :model-value="model[field.key] ?? ''" :options="choices(field)" :loading="fetching.has(field.catalog)"
                :flag-kind="field.type === 'managed-language' || field.catalog === 'languages' ? 'language' : undefined"
                :clearable="field.clearable ?? true"
                :placeholder="languageStore.text('candidate.ui.choose')" @update:model-value="set(field.key, $event)" />
            <ProfileEvidenceSelect v-else-if="field.type === 'evidence'" :id="`candidate-entry-${field.key}`"
                :kind="field.entryType" :selected="evidence" :model-value="model[field.key]" :multiple="field.multiple"
                :busy="busy" @update:model-value="set(field.key, $event)" />
            <FormMultiSelect v-else-if="field.type === 'reference-multi'" :model-value="model[field.key] ?? []"
                :clearable="field.clearable ?? true"
                :options="choices(field)" :loading="fetching.has(field.catalog)" @update:model-value="set(field.key, $event)" />
            <FormLanguageSelect v-else-if="field.type === 'language'" :model-value="model[field.key] ?? ''"
                @update:model-value="set(field.key, $event)" />
            <FormLocationSelect v-else-if="field.type === 'location'" :model-value="location" required-level="country"
                @update:model-value="setLocation" />
            <FormSkillsSelect v-else-if="['skill', 'skills'].includes(field.type)" :model-value="selectedSkills(field)"
                :single="field.type === 'skill'" @update:model-value="setSkills(field, $event)" />
            <FormTagInput v-else-if="field.type === 'tags'" :model-value="model[field.key] ?? []"
                :clearable="field.clearable ?? true"
                :max-length="field.maxlength ?? 150" @update:model-value="set(field.key, $event)" />
            <FormImageUpload v-else-if="field.type === 'image'" :model-value="model[field.key] ?? null" accept=".jpg,.jpeg,.png,.webp"
                :max-size="5242880" @update:model-value="set(field.key, $event)" @ready="emit('image-ready', $event)" />
            <FormFileUpload v-else-if="field.type === 'file'" :model-value="model[field.key] ?? null" :accept="field.accept"
                :multiple="field.multiple" :max-size="5242880" @update:model-value="set(field.key, $event)" />
        </FormField>
    </div>
</template>
