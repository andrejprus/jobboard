<script setup lang="ts">
import { useLanguageStore } from '@/stores/language';

defineProps<{ url: string; label: string; draft?: boolean }>();
const { text: t } = useLanguageStore();
</script>

<template>
    <div v-if="draft" class="space-y-2">
        <a :href="url" class="form-action" target="_blank" rel="noopener">{{ t('resumes.builder.openPdf') }}</a>
        <iframe :src="url" :title="label" class="resume-preview-frame" referrerpolicy="no-referrer" />
    </div>
    <a v-else :href="url" class="ui-link" target="_blank" rel="noopener" referrerpolicy="same-origin">{{ label }}</a>
</template>
