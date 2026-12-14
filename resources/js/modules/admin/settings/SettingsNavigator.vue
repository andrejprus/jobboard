<script setup lang="ts">
import { onMounted, onScopeDispose, ref } from 'vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import { useLanguageStore } from '@/stores/language';

const props = defineProps<{ items: { id: string; label: string; icon: string; changed?: boolean }[]; rail?: boolean }>();
const { text: t } = useLanguageStore();
const current = ref(props.items[0]?.id);
let observer: IntersectionObserver | undefined;

function focusPanel(id: string) {
    const target = document.getElementById(id);
    if (!target) return;
    current.value = id;
    target.focus({ preventScroll: true });
    target.scrollIntoView({ block: 'start' });
}

onMounted(() => {
    if (!props.rail || typeof IntersectionObserver === 'undefined') return;
    observer = new IntersectionObserver(entries => {
        const first = entries.find(entry => entry.isIntersecting);
        if (first) current.value = first.target.id;
    }, { rootMargin: '-15% 0px -65%' });
    for (const { id } of props.items) {
        const panel = document.getElementById(id);
        if (panel) observer.observe(panel);
    }
});
onScopeDispose(() => observer?.disconnect());
</script>

<template>
    <UiRegion as="nav" class="settings-nav ui-surface" :class="{ 'settings-nav-rail': rail }"
        :aria-label="t('components.tabs.label')" data-test="settings-navigation">
        <UiButton v-for="item in items" :key="item.id" variant="ghost" size="sm" :icon="item.icon"
            :aria-current="current === item.id ? 'location' : undefined" :aria-controls="item.id" @click="focusPanel(item.id)">
            {{ t(item.label) }}
            <template v-if="item.changed" #trailing>
                <span class="settings-mark"><span class="sr-only">{{ t('jobs.editor.status.unsaved') }}</span></span>
            </template>
        </UiButton>
    </UiRegion>
</template>
