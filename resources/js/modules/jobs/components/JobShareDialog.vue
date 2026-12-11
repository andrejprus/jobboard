<script setup lang="ts">
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';

defineProps<{ link: string; shareError: boolean; copied: boolean }>();
const emit = defineEmits<{ close: []; copy: [] }>();
const { text: t } = useLanguageStore();
</script>

<template>
    <UiModal open :title="t('jobs.detail.share')" :close-label="t('common.ui.close')" @update:open="!$event && emit('close')">
        <FormField icon="link" id="job-detail-share-url" :label="t('jobs.detail.linkLabel')">
            <FormInput :model-value="link" readonly data-autofocus @focus="($event.target as HTMLInputElement).select()" />
        </FormField>
        <p v-if="shareError" class="mt-2 text-sm text-secondary" role="status">{{ t('jobs.detail.copyManually') }}</p>
        <p v-if="copied" class="mt-2 text-sm text-success" role="status">{{ t('jobs.detail.linkCopied') }}</p>
        <template #footer><UiButton icon="copy" @click="emit('copy')">{{ t('jobs.detail.copyLink') }}</UiButton></template>
    </UiModal>
</template>
