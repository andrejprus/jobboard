<script setup lang="ts">
import { defineAsyncComponent } from 'vue';
import FormField from '@/components/forms/FormField.vue';
import { useLanguageStore } from '@/stores/language';

defineProps<{
    id: string;
    required: boolean;
    disabled: boolean;
    error?: string[];
}>();
const model = defineModel<string | Record<string, unknown> | null>({ required: true });
const Editor = defineAsyncComponent(() => import('@/components/forms/FormRichTextEditor.vue'));
const { text: t } = useLanguageStore();
</script>

<template>
    <FormField :id="id" name="cover_letter" :label="t(required ? 'editor.coverLetter' : 'editor.optionalCoverLetter')"
        :description="t('jobs.application.letterLimit')" :error="error" :required="required" :disabled="disabled">
        <Editor v-model="model" format="json" />
    </FormField>
</template>
