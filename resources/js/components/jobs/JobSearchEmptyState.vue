<script setup lang="ts">
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';

defineProps<{ filtered: boolean }>();
const emit = defineEmits<{ reset: [] }>();
const { text: t } = useLanguageStore();
</script>

<template>
    <StateBlock class="min-w-0" :title="t(filtered ? 'jobs.search.empty' : 'home.noOpenJobs')"
        :message="filtered ? t('candidate.discovery.searchHint') : ''">
        <template v-if="filtered" #action>
            <UiButton icon="restore" variant="secondary" size="sm" data-test="state-action" @click="emit('reset')">{{ t('jobs.search.reset') }}</UiButton>
        </template>
    </StateBlock>
</template>
