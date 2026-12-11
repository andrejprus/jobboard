<script setup>
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';

defineProps({ previous: Boolean, next: Boolean, busy: Boolean });
defineEmits(['previous', 'next']);
const { text: t } = useLanguageStore();
</script>

<template>
    <div v-if="previous || next" class="flex flex-wrap justify-between gap-2">
        <UiButton icon="back" variant="secondary" :disabled="busy || !previous" data-test="cursor-prev" @click="$emit('previous')">
            {{ t('jobs.search.previous') }}
        </UiButton>
        <UiButton icon="forward" variant="secondary" :disabled="busy || !next" data-test="cursor-next" @click="$emit('next')">
            {{ t('jobs.search.next') }}
        </UiButton>
    </div>
</template>
