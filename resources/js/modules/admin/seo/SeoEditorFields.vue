<script setup>
import { computed } from 'vue';
import UiEditorFields from '@/components/editors/UiEditorFields.vue';
import { FormField, FormInput } from '@/components/forms';
import { fieldIcon } from '@/components/forms/fieldIcons';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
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
    ...field,
    kind: field.options || field.key === 'locale' ? 'select' : field.kind ?? 'text',
    label: fieldLabel(field.key),
    description: field.key === 'search_path' ? t('seo_admin.search_help') : undefined,
    flagKind: field.key === 'locale' ? 'language' : undefined,
    placeholder: !field.required ? t('seo_admin.default_value') : undefined,
    rows: field.key === 'body' ? 6 : 3,
    icon: field.key.endsWith('_path') && !field.key.endsWith('image_path') ? 'link' : fieldIcon(field.key),
    options: field.key === 'locale'
        ? language.languages.map((locale) => ({ value: locale.code, label: locale.native_name || locale.name || locale.code }))
        : field.options?.map(value => ({ value, label: valueLabel(field.key, value) })),
})));
</script>

<template>
    <UiText v-if="section === 'templates'" inherit class="text-sm text-secondary">{{ t('seo_admin.template_help') }}</UiText>
    <UiRegion class="ui-editor-grid">
        <UiEditorFields :fields="controls" :values="form" :errors="errors" :busy="busy" @change="(key, value) => form[key] = value" />
    </UiRegion>
    <UiDisclosure v-if="section === 'templates'" icon="view" :summary="t('seo_admin.preview_context')">
        <UiRegion class="ui-editor-grid">
            <FormField v-for="key in Object.keys(context)" :name="`context.${key}`" :key="key" :label="fieldLabel(key)"
                :icon="fieldIcon(key)" :disabled="busy" :error="errors[`context.${key}`]">
                <FormInput v-model="context[key]" maxlength="400" />
            </FormField>
        </UiRegion>
    </UiDisclosure>
</template>
