<script setup>
import { computed } from 'vue';
import { FormMultiSelect, FormSelect } from '@/components/forms';
import InputActionButton from '@/components/forms/InputActionButton.vue';
import { useReferenceOptions } from '@/components/forms/formCatalog';
import JobField from '@/components/jobs/JobField.vue';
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
const extraCategories = computed(() => optionRows(props.categories.filter(({ id }) => id !== props.form.category_id)));

function chooseCategory(id) {
    emit('change', {
        category_id: id,
        additional_category_ids: (props.form.additional_category_ids ?? []).filter((category) => category !== id),
        subcategory_id: null,
        profession_id: null,
        specialization_id: null,
    });
}

function chooseSubcategory(id) {
    emit('change', { subcategory_id: id, profession_id: null, specialization_id: null });
}

function chooseProfession(value) {
    emit('change', { profession_id: value ? Number(value) : null, specialization_id: null });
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
        <JobFilterLookup :id="fieldId('profession_id')" name="profession_id" kind="professions"
            :label="t('candidate.search.profession')" :error="errors?.profession_id" :parent-id="professionParent"
            :disabled="professionParent == null" :model-value="String(form.profession_id ?? '')" @update:model-value="chooseProfession" />
        <JobFilterLookup :id="fieldId('specialization_id')" name="specialization_id" kind="positions"
            :label="t('jobForm.taxonomy.specialization')" :error="errors?.specialization_id" :parent-id="form.profession_id"
            :disabled="form.profession_id == null" :model-value="String(form.specialization_id ?? '')"
            @update:model-value="emit('change', { specialization_id: $event ? Number($event) : null })" />
        <details class="sm:col-span-2">
            <summary class="cursor-pointer text-sm font-medium">{{ t('jobForm.taxonomy.additionalCategories') }}</summary>
            <JobField name="additional_category_ids" :label="t('jobForm.taxonomy.additionalCategories')" :errors="errors" class="mt-2">
                <FormMultiSelect icon="category" :model-value="form.additional_category_ids" :options="extraCategories"
                    @update:model-value="emit('change', { additional_category_ids: $event })">
                    <template #option="{ option }">{{ option.label }}</template>
                </FormMultiSelect>
            </JobField>
        </details>
    </div>
</template>
