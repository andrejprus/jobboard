<script setup>
import { computed } from 'vue';
import { FormCheckbox, FormField, FormInput, FormSelect, FormTextarea } from '@/components/forms';
import { fieldIcon } from '@/components/forms/fieldIcons';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';
import { fields } from './fields';
import { useSeoLabels } from './useSeoLabels';

const { section } = defineProps({
    section: { type: String, required: true },
    errors: { type: Object, required: true },
    busy: Boolean,
});
const form = defineModel({ type: Object, required: true });
const context = defineModel('context', { type: Object, required: true });
const { fieldLabel, valueLabel } = useSeoLabels(section);
const language = useLanguageStore();
const { text: t } = language;
const controls = computed(() => fields[section].map(field => ({
    ...field, icon: field.key.endsWith('_path') && !field.key.endsWith('image_path') ? 'link' : fieldIcon(field.key),
    options: field.key === 'locale'
        ? language.languages.map((locale) => ({ value: locale.code, label: locale.native_name || locale.name || locale.code }))
        : field.options?.map(value => ({ value, label: valueLabel(field.key, value) })),
})));
</script>

<template>
    <UiText v-if="section === 'templates'" inherit class="text-sm text-secondary">{{ t('seo_admin.template_help') }}</UiText>
    <UiRegion layout="columns">
        <FormField v-for="field in controls" :key="field.key" :name="field.key" :icon="field.icon"
            :description="field.key === 'search_path' ? t('seo_admin.search_help') : undefined"
            :label="field.kind === 'flag' ? undefined : fieldLabel(field.key)" :required="field.required" :disabled="busy"
            :error="errors[field.key]" class="min-w-0" :class="{ 'sm:col-span-2': field.kind === 'textarea' }">
            <FormCheckbox v-if="field.kind === 'flag'" v-model="form[field.key]" :icon="field.icon" :label="fieldLabel(field.key)" />
            <FormSelect v-else-if="field.options" v-model="form[field.key]" :icon="field.icon" :options="field.options"
                :flag-kind="field.key === 'locale' ? 'language' : undefined" :placeholder="!field.required ? t('seo_admin.default_value') : undefined" />
            <FormTextarea v-else-if="field.kind === 'textarea'" v-model="form[field.key]" :maxlength="field.max" :rows="field.key === 'body' ? 6 : 3" />
            <FormInput v-else v-model="form[field.key]" :maxlength="field.max" />
        </FormField>
    </UiRegion>
    <details v-if="section === 'templates'" class="rounded-lg border border-subtle bg-surface-muted p-3">
        <summary class="cursor-pointer font-semibold">
            <UiIcon name="view" class="me-1" decorative />{{ t('seo_admin.preview_context') }}
        </summary>
        <UiRegion layout="columns" class="mt-3">
            <FormField v-for="key in Object.keys(context)" :name="`context.${key}`" :key="key" :label="fieldLabel(key)"
                :icon="fieldIcon(key)" :disabled="busy" :error="errors[`context.${key}`]">
                <FormInput v-model="context[key]" maxlength="400" />
            </FormField>
        </UiRegion>
    </details>
</template>
