<script setup>
import { computed, useTemplateRef, watch } from 'vue';
import UiTabs from '@/components/navigation/UiTabs.vue';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import { tabItems } from '../catalogTabs';
import '../../../../scss/layouts/_admin-catalog.scss';

const props = defineProps({ config: Object, statuses: Array, meta: Object, value: String, loading: Boolean });
const emit = defineEmits(['select']);
const language = useLanguageStore();
const items = computed(() => tabItems(props.config, props.statuses, props.meta, language));
const tabs = useTemplateRef('tabs');

// При смене ширины прокручиваем только ряд вкладок, сохраняя позицию таблицы.
watch([tabs, items, () => props.value], ([component], _, cleanup) => {
    const list = component?.$el.querySelector('[role="tablist"]');
    const active = list?.querySelector('[aria-selected="true"]');
    if (!active) return;
    const reveal = () => {
        if (list.scrollWidth <= list.clientWidth) return;
        const bounds = list.getBoundingClientRect();
        const tab = active.getBoundingClientRect();
        if (tab.left < bounds.left) list.scrollLeft += tab.left - bounds.left;
        else if (tab.right > bounds.right) list.scrollLeft += tab.right - bounds.right;
    };
    reveal();
    if (typeof ResizeObserver === 'function') {
        const observer = new ResizeObserver(reveal);
        observer.observe(list);
        cleanup(() => observer.disconnect());
    }
}, { flush: 'post' });
</script>

<template>
    <UiTabs v-if="config" ref="tabs" class="admin-catalog-tabs" :items="items" :model-value="value || 'all'"
        :label="language.text(config.label ?? 'common.ui.status')" @update:model-value="emit('select', $event)">
        <template #tab="{ item }">
            <span>{{ item.label }}</span>
            <span class="catalog-tab-count" :class="{ 'motion-safe:animate-pulse': loading }" :aria-busy="loading || undefined">
                {{ item.count == null ? '—' : formatNumber(item.count, undefined, language.current) }}
            </span>
        </template>
        <template #shared><slot /></template>
    </UiTabs>
    <slot v-else />
</template>
