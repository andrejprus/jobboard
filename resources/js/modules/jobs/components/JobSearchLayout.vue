<script setup lang="ts">
import { nextTick, ref, useTemplateRef, watch } from 'vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import { jobSearchFiltersId } from '../utils/searchFilters';

export type PreviewMode = 'none' | 'drawer' | 'inline';
const props = defineProps<{ activeFilterCount: number; filtered: boolean; inlinePreview: boolean; advanced: boolean }>();
const emit = defineEmits<{ close: [] }>();
const drawer = defineModel<boolean>('drawer', { required: true });
const previewMode = defineModel<PreviewMode>('previewMode', { required: true });

const { text: t } = useLanguageStore();
const filterTrigger = useTemplateRef<HTMLElement>('filterTrigger');
const filterPanel = useTemplateRef<HTMLElement>('filterPanel');
const columns = useTemplateRef<HTMLElement>('columns');
const desktopFilters = ref(false);

watch(columns, (element, _, onCleanup) => {
    if (!element) return;
    const measure = () => {
        const mode = getComputedStyle(element).getPropertyValue('--job-preview-mode').trim();
        previewMode.value = mode === 'drawer' || mode === 'inline' ? mode : 'none';
        desktopFilters.value = Boolean(filterPanel.value?.getClientRects().length);
        if (drawer.value && desktopFilters.value) {
            drawer.value = false;
            void nextTick(() => filterPanel.value?.focus());
        }
    };

    measure();
    let frame = 0;
    const observer = new ResizeObserver(() => {
        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(measure);
    });
    observer.observe(element);
    onCleanup(() => {
        cancelAnimationFrame(frame);
        observer.disconnect();
    });
}, { flush: 'post' });

watch([() => props.advanced, filterTrigger, filterPanel], ([open, trigger, panel], [wasOpen]) => {
    if (!open) {
        if (wasOpen && drawer.value) emit('close');
        return;
    }
    if (!trigger || !panel) return;
    if (trigger.getClientRects().length) {
        drawer.value = true;
    } else {
        panel.focus({ preventScroll: true });
        panel.scrollIntoView({ block: 'start' });
    }
}, { flush: 'post' });

function restorePreviewFocus(href: string, canPreview: boolean) {
    const titles = columns.value?.querySelectorAll<HTMLAnchorElement>('[data-test="job-card"] header a');
    const title = Array.from(titles ?? []).find((link) => link.getAttribute('href') === href);
    const trigger = canPreview ? title?.closest('article')?.querySelector<HTMLButtonElement>('.job-preview-trigger button') : undefined;
    const target = trigger ?? title ?? document.getElementById('job-search-results');
    target?.focus({ preventScroll: true });
}

function openDrawer() {
    focusTrigger();
    drawer.value = true;
}

function focusTrigger() {
    filterTrigger.value?.querySelector('button')?.focus({ preventScroll: true });
}

defineExpose({ restorePreviewFocus, focusTrigger });
</script>

<template>
    <div class="job-search-refinements" :data-filtered="filtered">
        <div ref="filterTrigger" class="job-filter-trigger">
            <UiButton variant="secondary" icon="filters" aria-haspopup="dialog" :aria-expanded="drawer" @click="openDrawer">
                {{ t('home.search.filters') }}
                <span v-if="activeFilterCount" class="job-search-filter-count" aria-hidden="true">{{ activeFilterCount }}</span>
            </UiButton>
        </div>
        <slot name="chips" />
    </div>

    <slot name="profile" />

    <div ref="columns" class="job-search-columns" :data-preview="inlinePreview">
        <aside :id="jobSearchFiltersId" ref="filterPanel" tabindex="-1" class="job-search-sidebar job-search-panel" :aria-label="t('home.search.filters')">
            <div class="job-search-sidebar-header">
                <UiHeading as="h2" size="sm" class="flex items-center gap-2">
                    <UiIcon name="filters" size="navigation" class="text-primary" />{{ t('home.search.filters') }}
                </UiHeading>
                <span v-if="activeFilterCount" class="job-search-filter-count" aria-hidden="true">{{ activeFilterCount }}</span>
            </div>
            <slot v-if="desktopFilters && !drawer" name="filters" />
        </aside>

        <slot />
        <slot name="preview" />
    </div>
</template>
