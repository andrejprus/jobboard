<script setup lang="ts">
import { onScopeDispose, ref, watch } from 'vue';
import { onBeforeRouteLeave } from 'vue-router';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import { useLanguageStore } from '@/stores/language';

const props = defineProps<{ changed: boolean; busy: boolean }>();
const { text: t } = useLanguageStore();
const pending = ref(false);
let resolveNavigation: ((leave: boolean) => void) | undefined;

function finish(leave: boolean) {
    pending.value = false;
    resolveNavigation?.(leave);
    resolveNavigation = undefined;
}

function canDiscard() {
    if (props.busy) return false;
    if (!props.changed) return true;
    if (pending.value) return false;
    pending.value = true;
    return new Promise<boolean>((resolve) => { resolveNavigation = resolve; });
}

onBeforeRouteLeave(canDiscard);
defineExpose({
    async reload(load: () => Promise<void>) {
        if (await canDiscard() && !props.busy) await load();
    },
});

function beforeUnload(event: BeforeUnloadEvent) {
    event.preventDefault();
    event.returnValue = '';
}
watch(() => props.changed || props.busy, (protectedState, previous, onCleanup) => {
    if (!protectedState || typeof window === 'undefined') return;
    window.addEventListener('beforeunload', beforeUnload);
    onCleanup(() => window.removeEventListener('beforeunload', beforeUnload));
}, { immediate: true });
onScopeDispose(() => finish(false));
</script>

<template>
    <UiConfirmDialog :open="pending" :title="t('jobs.editor.status.unsaved')" :description="t('confirmation.discardDescription')"
        :confirm-label="t('admin.translations.discard')" @cancel="finish(false)" @confirm="finish(true)" />
</template>
