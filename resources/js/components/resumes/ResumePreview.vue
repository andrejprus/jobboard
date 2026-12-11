<script setup lang="ts">
import UiLink from '@/components/ui/UiLink.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';

defineProps<{ url: string; label: string; draft?: boolean }>();
const { text: t } = useLanguageStore();
</script>

<template>
    <div v-if="draft" class="space-y-2">
        <UiButton :href="url" icon="view" variant="secondary" target="_blank" rel="noopener">{{ t('resumes.builder.openPdf') }}</UiButton>
        <iframe :src="url" :title="label" class="resume-preview-frame" referrerpolicy="no-referrer" />
    </div>
    <UiLink v-else :href="url" purpose="record" target="_blank" rel="noopener" referrerpolicy="same-origin">{{ label }}</UiLink>
</template>
