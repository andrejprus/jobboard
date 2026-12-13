<script setup lang="ts">
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';

defineProps<{ error: string; errorState: string; fieldMessages: string[] }>();
defineEmits<{ retry: []; reset: [] }>();

const { text: t } = useLanguageStore();
</script>

<template>
    <StateBlock :state="errorState" :message="error"
        :action-label="fieldMessages.length || ['forbidden', 'not-found'].includes(errorState) ? '' : t('jobs.search.retry')" @action="$emit('retry')">
        <p>{{ error }}</p>
        <ul v-if="fieldMessages.length" class="mt-2 space-y-1">
            <li v-for="message in fieldMessages" :key="message">{{ message }}</li>
        </ul>
        <template v-if="fieldMessages.length" #action>
            <UiButton icon="restore" variant="secondary" @click="$emit('reset')">{{ t('jobs.search.reset') }}</UiButton>
        </template>
    </StateBlock>
</template>
