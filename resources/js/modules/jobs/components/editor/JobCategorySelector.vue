<script setup>
import { computed, nextTick, ref, shallowRef } from 'vue';
import { FormMultiSelect, FormSelect } from '@/components/forms';
import InputActionButton from '@/components/forms/InputActionButton.vue';
import { useReferenceOptions } from '@/components/forms/formCatalog';
import JobField from '@/components/jobs/JobField.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import JobFilterLookup from '../JobFilterLookup.vue';
import { fieldId, optionRows } from '../../schemas/jobFormFields';

const props = defineProps({ form: { type: Object, required: true }, categories: { type: Array, required: true }, errors: Object });
const emit = defineEmits(['change']);
const language = useLanguageStore();
const { text: t } = language;
const parent = computed(() => props.categories.find((entry) => entry.id === props.form.category_id)?.registry_id ?? null);
const children = useReferenceOptions(() => parent.value === null ? null : 'subcategories', {
    locale: () => language.current,
    parentId: parent,
});
const selectableSubcategories = computed(() => children.options.value.map(({ value, label }) => ({ value, label })));
const professionParent = computed(() => props.form.subcategory_id ?? parent.value);
const searchAll = ref(false);
const resolvedProfession = shallowRef();
const currentProfession = computed(() => resolvedProfession.value?.id === props.form.profession_id ? resolvedProfession.value : undefined);
const lpkCodes = computed(() => {
    const entry = currentProfession.value;
    return entry?.lpk && entry.sodra_k6 ? `LPK 2023 · ${entry.code} / 1-SD K6 · ${entry.sodra_k6}` : null;
});
const extraCategories = computed(() => {
    const linked = currentProfession.value?.related_category_ids ?? [];
    const selected = props.form.additional_category_ids ?? [];
    return optionRows(props.categories.filter(({ id, registry_id }) => id !== props.form.category_id
        && (!registry_id || linked.includes(id) || selected.includes(id))));
});

function resolveProfession(entry) {
    resolvedProfession.value = entry;
}

async function changeSearchScope() {
    searchAll.value = !searchAll.value;
    await nextTick();
    document.getElementById(fieldId('profession_id'))?.focus();
}

function chooseCategory(id) {
    if (id === props.form.category_id) return;
    searchAll.value = false;
    emit('change', {
        category_id: id,
        additional_category_ids: [],
        subcategory_id: null,
        profession_id: null,
        specialization_id: null,
    });
}

function chooseSubcategory(id) {
    if (id === props.form.subcategory_id) return;
    searchAll.value = false;
    emit('change', { subcategory_id: id, profession_id: null, specialization_id: null, additional_category_ids: [] });
}

function chooseProfession(entry) {
    resolveProfession(entry);
    if (entry) searchAll.value = false;
    const category = entry?.category_id ?? props.form.category_id;
    emit('change', {
        profession_id: entry?.id ?? null,
        subcategory_id: entry ? entry.subcategory_id ?? null : props.form.subcategory_id,
        category_id: category,
        additional_category_ids: (props.form.additional_category_ids ?? [])
            .filter((id) => id !== category && entry?.related_category_ids?.includes(id)),
        specialization_id: entry?.id === props.form.profession_id ? props.form.specialization_id : null,
    });
}
</script>

<template>
    <div class="grid min-w-0 gap-4 sm:grid-cols-2">
        <JobField :model-value="form.category_id" name="category_id" :label="t('common.ui.professional-category')" :errors="errors"
            :control="FormSelect" :options="optionRows(categories)" :placeholder="t('candidate.ui.choose')"
            :empty-value="null" clear-required required @update:model-value="chooseCategory" />
        <JobField :model-value="form.subcategory_id" name="subcategory_id" :label="t('jobForm.ui.subcategory')" :errors="errors"
            :control="FormSelect" :options="selectableSubcategories" :placeholder="t('candidate.ui.choose')" :empty-value="null"
            :loading="children.loading.value" :disabled="parent == null"
            @update:model-value="chooseSubcategory">
            <template v-if="children.error.value" #default>
                <FormSelect icon="category" :model-value="form.subcategory_id" :disabled="true" :placeholder="t('common.reference.unavailable')">
                    <template #actions>
                        <InputActionButton action="refresh" @click="children.reload()" />
                    </template>
                </FormSelect>
            </template>
        </JobField>
        <div class="min-w-0 space-y-1">
            <JobFilterLookup :id="fieldId('profession_id')" name="profession_id" kind="professions"
                :label="t('candidate.search.profession')" :error="errors?.profession_id" :parent-id="searchAll ? undefined : professionParent"
                :model-value="String(form.profession_id ?? '')" @selection="chooseProfession" @resolved="resolveProfession" />
            <p v-if="lpkCodes" role="status" class="flex items-start gap-2 text-sm text-secondary tabular-nums">
                <UiIcon name="verification" /><bdi dir="ltr">{{ lpkCodes }}</bdi>
            </p>
            <UiButton v-if="professionParent" icon="search" size="sm" variant="ghost" :aria-controls="fieldId('profession_id')"
                @click="changeSearchScope">
                {{ t(searchAll ? 'jobForm.taxonomy.searchSelectedBranch' : 'jobForm.taxonomy.searchAllProfessions') }}
            </UiButton>
        </div>
        <JobFilterLookup v-if="form.profession_id || form.specialization_id" :id="fieldId('specialization_id')" name="specialization_id" kind="positions"
            :label="t('jobForm.taxonomy.specialization')" :error="errors?.specialization_id" :parent-id="form.profession_id"
            :disabled="form.profession_id == null" :model-value="String(form.specialization_id ?? '')"
            @update:model-value="emit('change', { specialization_id: $event ? Number($event) : null })" />
        <details v-if="extraCategories.length || form.additional_category_ids?.length" class="sm:col-span-2">
            <summary class="cursor-pointer text-sm font-medium">
                <UiIcon name="category" class="me-1" decorative /> {{ t('jobForm.taxonomy.additionalCategories') }}
            </summary>
            <JobField name="additional_category_ids" :label="t('jobForm.taxonomy.additionalCategories')" :errors="errors" class="mt-2">
                <FormMultiSelect icon="category" :model-value="form.additional_category_ids" :options="extraCategories"
                    @update:model-value="emit('change', { additional_category_ids: $event })">
                    <template #option="{ option }">{{ option.label }}</template>
                </FormMultiSelect>
            </JobField>
        </details>
    </div>
</template>
