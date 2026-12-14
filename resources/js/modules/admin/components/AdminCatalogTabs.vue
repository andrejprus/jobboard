<script setup>
import { computed } from 'vue';
import UiTabs from '@/components/navigation/UiTabs.vue';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import { tabItems } from '../catalogTabs';
import '../../../../scss/layouts/_admin-catalog.scss';

const props = defineProps({ config: Object, statuses: Array, meta: Object, value: String, loading: Boolean });
const emit = defineEmits(['select']);
const language = useLanguageStore();
const items = computed(() => tabItems(props.config, props.statuses, props.meta, language));
</script>

<template>
    <UiTabs v-if="config" class="admin-catalog-tabs" :items="items" :model-value="value || 'all'"
        :label="language.text(config.label ?? 'common.ui.status')" @update:model-value="emit('select', $event)">
        <template #tab="{ item }">
            <span>{{ item.label }}</span>
            <span class="catalog-tab-count" :class="{ 'animate-pulse': loading }">
                {{ item.count == null ? '—' : formatNumber(item.count, undefined, language.current) }}
            </span>
        </template>
        <template #shared><slot /></template>
    </UiTabs>
    <slot v-else />
</template>
