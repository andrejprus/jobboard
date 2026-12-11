<script setup lang="ts">
import UiDrawer from '@/components/overlays/UiDrawer.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import { jobSearchFilterFormId } from '../utils/searchFilters';

const open = defineModel<boolean>('open', { required: true });
defineProps<{ filtered: boolean }>();
const emit = defineEmits<{ reset: [] }>();
const { text: t } = useLanguageStore();
</script>

<template>
    <UiDrawer v-model:open="open" :title="t('home.search.filters')" :close-label="t('common.ui.close')">
        <slot />
        <template #footer>
            <slot name="save" />
            <UiButton icon="restore" v-if="filtered" variant="secondary" @click="emit('reset')">{{ t('jobs.search.reset') }}</UiButton>
            <UiButton icon="filters" type="submit" :form="jobSearchFilterFormId" class="flex-1">{{ t('common.ui.apply-filters') }}</UiButton>
        </template>
    </UiDrawer>
</template>
