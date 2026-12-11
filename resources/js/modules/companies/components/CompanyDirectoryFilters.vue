<script setup lang="ts">
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import { computed, reactive, watch } from 'vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormSearchInput from '@/components/forms/FormSearchInput.vue';
import FormLocationSelect from '@/components/forms/FormLocationSelect.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import { useReferenceOptions } from '@/components/forms/formCatalog';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import type { CompanyDirectorySelection } from '../composables/useCompanyDirectory';

const props = defineProps<{
    filters: CompanyDirectorySelection;
    errors: Record<string, string[]>;
    busy: boolean;
}>();
const emit = defineEmits<{ apply: [selection: CompanyDirectorySelection]; clear: [] }>();
const language = useLanguageStore();
const { text: t } = language;
const draft = reactive({ ...props.filters });
watch(() => props.filters, (next) => Object.assign(draft, next));

const industry = useReferenceOptions('industries', { locale: () => language.current });
const industryId = computed({
    get: () => draft.industry_id ?? '',
    set: (value: number | '') => { draft.industry_id = value === '' ? null : value; },
});
const location = computed({
    get: () => ({ country: draft.country_code, region: null, city: null }),
    set: (value: { country: string | null }) => { draft.country_code = value.country; },
});
const canClear = computed(() => Object.values(draft).some(Boolean) || Object.values(props.filters).some(Boolean));

function clear() {
    Object.assign(draft, { q: '', country_code: null, industry_id: null, size: '', verified: false, has_jobs: false });
    emit('clear');
}
</script>

<template>
    <form class="ui-surface space-y-4 p-4 sm:p-5" :aria-label="t('common.ui.apply-filters')"
        @submit.prevent="emit('apply', { ...draft })">
        <FormField id="company-directory-query" name="q" :label="t('common.ui.search')" :error="errors.q">
            <FormSearchActions>
                <FormSearchInput v-model="draft.q" maxlength="100">
                    <template #prefix><UiIcon name="search" /></template>
                </FormSearchInput>
                <template #actions>
                    <UiButton icon="filters" type="submit" :disabled="busy" :title="t('common.ui.apply-filters')">
                        <span class="sr-only sm:not-sr-only">{{ t('common.ui.apply-filters') }}</span>
                    </UiButton>
                    <UiButton icon="restore" v-if="canClear" variant="secondary" :title="t('jobs.search.reset')" @click="clear">
                        <span class="sr-only sm:not-sr-only">{{ t('jobs.search.reset') }}</span>
                    </UiButton>
                </template>
            </FormSearchActions>
        </FormField>
        <div class="grid items-start gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <FormField id="company-directory-country" name="country_code" :error="errors.country_code">
                <FormLocationSelect v-model="location" max-level="country" />
            </FormField>
            <FormField id="company-directory-industry" name="industry_id" :label="t('company.editor.field.industry')"
                :loading="industry.loading.value" :error="errors.industry_id ?? (industry.error.value ? t('common.reference.unavailable') : undefined)">
                <FormSelect v-model="industryId" :options="industry.options.value" :placeholder="t('company.editor.selectIndustry')" />
                <UiButton icon="refresh" v-if="industry.error.value" variant="ghost" size="sm" @click="industry.reload">{{ t('common.retry') }}</UiButton>
            </FormField>
            <FormField id="company-directory-size" name="size" :label="t('company.editor.field.size')"
                :description="t('company.directory.sizeHint')" :error="errors.size">
                <FormInput v-model="draft.size" maxlength="100" />
            </FormField>
        </div>
        <div class="flex flex-wrap items-center gap-x-5 gap-y-3">
            <FormCheckbox v-model="draft.verified" :label="t('jobs.search.verifiedCompany')" />
            <FormCheckbox v-model="draft.has_jobs" :label="t('company.directory.hiringOnly')" />
        </div>
    </form>
</template>
