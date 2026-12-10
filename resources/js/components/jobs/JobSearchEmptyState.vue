<script setup lang="ts">
import StateBlock from '@/components/feedback/StateBlock.vue';
import { useLanguageStore } from '@/stores/language';

defineProps<{ filtered: boolean }>();
const emit = defineEmits<{ reset: [] }>();
const { text: t } = useLanguageStore();
</script>

<template>
    <StateBlock :title="t(filtered ? 'jobs.search.empty' : 'home.noOpenJobs')"
        :message="filtered ? t('candidate.discovery.searchHint') : ''"
        :action-label="filtered ? t('jobs.search.reset') : ''" @action="emit('reset')" />
</template>
