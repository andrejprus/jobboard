<script setup lang="ts">
import { computed } from 'vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { FormField, FormTextarea } from '@/components/forms';
import UiHeading from '@/components/ui/UiHeading.vue';
import { displayName } from '@/modules/jobs/utils/jobPresentation';
import { useLanguageStore } from '@/stores/language';

const props = defineProps<{
    original?: Record<string, string>;
    missingLocales?: string[];
    lpk?: boolean;
    descriptions?: boolean;
    busy?: boolean;
    errors: Record<string, string | string[]>;
}>();
const labels = defineModel<Record<string, string>>({ required: true });
const field = computed(() => props.descriptions ? 'description_labels' : 'labels');
const title = computed(() => props.descriptions ? 'reference-descriptions' : 'reference-translations');
const language = useLanguageStore();
const { text: t } = language;
const locales = computed(() => [...new Set([
    ...language.languages.map(({ code }) => code),
    language.current,
    ...Object.keys(props.original ?? {}),
    ...(props.missingLocales ?? []),
])].map((code) => ({ code, name: displayName(language.current, 'language', code) })));

function update(code: string, value: string) {
    if (props.busy || (props.lpk && code === 'lt')) return;
    labels.value = { ...labels.value, [code]: value };
}
</script>

<template>
    <section class="grid min-w-0 gap-4 sm:grid-cols-2" :aria-labelledby="title">
        <UiHeading as="h3" :id="title" class="sm:col-span-2">{{ t(descriptions ? 'admin.taxonomy.descriptions' : 'admin.references.localizedNames') }}</UiHeading>
        <FormField v-for="{ code, name } in locales" :key="code" :name="`${field}.${code}`" icon="languages" :label="name"
            :readonly="lpk && code === 'lt'" :required="!!original?.[code]?.trim() && !(lpk && code === 'lt')"
            :description="labels[code]?.trim() ? undefined : t('admin.translations.noValue')"
            :error="errors[`${field}.${code}`]" :disabled="busy">
            <template #label><UiFlagLabel :locale="code" :label="name" /></template>
            <FormTextarea icon="languages" :lang="code" dir="auto" class="field-sizing-content wrap-anywhere" :maxlength="descriptions ? 3000 : 256"
                :rows="descriptions ? 5 : Math.max(1, Math.ceil((labels[code]?.length ?? 0) / 18))"
                :model-value="labels[code] ?? ''" @update:model-value="update(code, $event)" />
        </FormField>
    </section>
</template>
