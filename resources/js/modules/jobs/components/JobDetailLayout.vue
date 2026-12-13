<script setup lang="ts">
import { ref, useTemplateRef, watch } from 'vue';
import { useLanguageStore } from '@/stores/language';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiButton from '@/components/ui/UiButton.vue';

defineProps<{ showApplyShortcut: boolean; applyLabel: string }>();
defineEmits<{ apply: [] }>();

const { text: t } = useLanguageStore();
const applyPanel = useTemplateRef<HTMLElement>('applyPanel');
const reportPanel = useTemplateRef<HTMLElement>('reportPanel');
const mobileAction = useTemplateRef<HTMLElement>('mobileAction');
const sidebar = useTemplateRef<HTMLElement>('sidebar');
const sidebarFits = ref(false);
const sidebarClearance = 64;
watch(sidebar, (element, _, onCleanup) => {
    sidebarFits.value = false;
    if (!element || typeof ResizeObserver !== 'function') return;
    const measure = () => { sidebarFits.value = element.offsetHeight + sidebarClearance <= window.innerHeight; };
    const observer = new ResizeObserver(measure);
    observer.observe(element);
    window.addEventListener('resize', measure, { passive: true });
    measure();
    onCleanup(() => {
        observer.disconnect();
        window.removeEventListener('resize', measure);
    });
}, { flush: 'post' });
const applyInView = ref(false);
const dockHeight = ref(0);
const visibleApplicationFraction = 0.6;
watch(mobileAction, (dock, _, onCleanup) => {
    if (!dock) return;
    const measure = () => {
        const height = Math.ceil(dock.getBoundingClientRect().height);
        if (height > 0) dockHeight.value = height;
    };
    measure();
    if (typeof ResizeObserver !== 'function') return;
    const observer = new ResizeObserver(measure);
    observer.observe(dock);
    onCleanup(() => observer.disconnect());
}, { flush: 'post' });

watch([applyPanel, dockHeight], ([panel, height], _, onCleanup) => {
    if (!panel) applyInView.value = false;
    if (!panel || typeof IntersectionObserver !== 'function') return;
    const observer = new IntersectionObserver(([entry]) => { applyInView.value = entry.intersectionRatio >= visibleApplicationFraction; }, {
        rootMargin: `0px 0px -${height}px 0px`,
        threshold: visibleApplicationFraction,
    });
    observer.observe(panel);
    onCleanup(() => observer.disconnect());
}, { flush: 'post' });

function focusTarget(action: 'report' | 'apply', lookupFailed: boolean) {
    const report = action === 'report';
    const panel = report ? reportPanel.value : applyPanel.value;
    if (!panel) return;
    let target = panel;
    if (report) {
        const form = panel.querySelector('details');
        if (form) form.open = true;
        target = panel.querySelector<HTMLElement>('summary, a[href]') ?? panel;
    } else if (lookupFailed) {
        target = panel.querySelector<HTMLElement>('[data-test="application-lookup-error"] button') ?? panel;
    }
    target.focus({ preventScroll: true });
    panel.scrollIntoView?.({ block: 'start' });
    return !report && !lookupFailed;
}

defineExpose({ focusTarget });
</script>

<template>
  <div class="job-detail-page mt-5 space-y-5">
    <slot name="header" :mobile-action="mobileAction" />
    <div class="job-detail-columns">
      <aside ref="sidebar" class="job-detail-sidebar min-w-0 space-y-4" :class="{ 'job-detail-sidebar-sticky': sidebarFits }"
        :aria-label="t('jobs.detail.overview')" data-test="job-detail-sidebar">
        <slot name="overview" />
        <section id="apply" ref="applyPanel" tabindex="-1" class="job-detail-panel job-detail-apply border-info-line" aria-labelledby="job-apply-heading" data-test="apply-panel">
          <UiHeading as="h2" id="job-apply-heading">{{ t('jobs.ui.apply') }}</UiHeading>
          <slot name="application" />
        </section>
      </aside>

      <div class="job-detail-body min-w-0 space-y-4">
        <slot />
        <div v-if="$slots.report" id="report" ref="reportPanel" tabindex="-1" class="job-detail-report">
          <slot name="report" />
        </div>
      </div>
    </div>

    <slot name="related" />
    <div v-if="showApplyShortcut && !applyInView" ref="mobileAction" class="job-detail-mobile-action" data-test="job-mobile-apply">
      <UiButton icon="forward" class="flex-1" data-test="job-mobile-application" @click="$emit('apply')">{{ applyLabel }}</UiButton>
    </div>
  </div>
</template>
