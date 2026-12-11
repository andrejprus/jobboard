<script setup lang="ts">
import { ref } from 'vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormMultiSelect from '@/components/forms/FormMultiSelect.vue';
import { useReferenceOptions } from '@/components/forms/formCatalog';
import { useLanguageStore } from '@/stores/language';

const props = defineProps<{ kind: string; label: string; name: string; error?: string[]; allowSearch?: boolean }>();
const model = defineModel<number[]>({ default: () => [] });
const language = useLanguageStore();
const { text: t } = language;
const term = ref('');
const { options, loading, error: unavailable } = useReferenceOptions(() => props.kind, {
    locale: () => language.current, query: term, maxPages: 12,
});
</script>

<template>
    <div class="space-y-2">
        <FormField icon="search" v-if="allowSearch" :id="'company-filter-search-' + name" :label="t('common.fields.search') + ' · ' + label">
            <FormInput v-model="term" maxlength="80" />
        </FormField>
        <FormField :id="'company-filter-' + name" :label="label" :name="name"
            :error="error ?? (unavailable ? t('common.reference.unavailable') : undefined)">
            <FormMultiSelect v-model="model" :options="options" :aria-busy="loading || undefined">
                <template #option="{ option }">{{ option.label }}</template>
            </FormMultiSelect>
        </FormField>
    </div>
</template>
