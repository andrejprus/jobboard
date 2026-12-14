<script setup>
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import { computed } from 'vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';
import { geographyLocales, useGeographyLabels } from '../labels';

const labels = defineModel({ type: Object, required: true });
const props = defineProps({ errors: { type: Object, required: true }, busy: Boolean });
const languageStore = useLanguageStore();
const { locale, text } = useGeographyLabels();
const names = computed(() => new Intl.DisplayNames([locale.value], { type: 'language' }));
const locales = computed(() => {
    const active = languageStore.languages.map(({ code }) => code);
    return [...new Set([...(active.length ? active : geographyLocales), ...Object.keys(labels.value)])];
});
const invalid = computed(() => Object.keys(props.errors).some((field) => field === 'labels' || field.startsWith('labels.')));

function languageName(code) {
    try {
        return names.value.of(code);
    } catch (error) {
        if (!(error instanceof RangeError)) throw error;
        return code;
    }
}
</script>

<template>
    <UiDisclosure class="geography-editor-translations" :open="invalid || undefined" summary-class="">
        <template #summary>
            <UiIcon name="languages" decorative />
            <span>{{ text('labels') }}</span>
            <UiIcon name="expand" decorative />
        </template>
        <div class="geography-editor-grid">
            <FormField v-for="code in locales" :key="code" :name="'labels.' + code" :label="languageName(code)"
                icon="languages" :loading="busy" :error="errors['labels.' + code]">
                <template #label><UiFlagLabel :locale="code" :label="languageName(code)" /></template>
                <FormInput v-model="labels[code]" maxlength="255" :lang="code" dir="auto" />
            </FormField>
        </div>
    </UiDisclosure>
</template>
