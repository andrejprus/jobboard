<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';
import { onboardingFocus } from '../steps';

const route = useRoute();
const { text: t } = useLanguageStore();
const mounted = ref(false);
onMounted(() => { mounted.value = true; });

watch([() => route.fullPath, mounted], (_, __, onCleanup) => {
    const id = onboardingFocus(route.name, route.query.focus);
    if (!mounted.value || !id) return;

    const focusTarget = () => {
        const target = document.getElementById(id);
        if (!target) return false;
        target.scrollIntoView?.({ block: 'center' });
        target.focus({ preventScroll: true });
        return true;
    };

    if (focusTarget()) return;
    const observer = new MutationObserver(() => {
        if (focusTarget()) observer.disconnect();
    });
    const main = document.getElementById('main');
    if (main) observer.observe(main, { childList: true, subtree: true });
    onCleanup(() => observer.disconnect());
}, { immediate: true, flush: 'post' });

</script>

<template>
    <div class="mb-4">
        <UiButton variant="secondary" :to="{ name: String(route.meta.cabinet) + '.onboarding', query: { company_id: route.query.company_id } }">
            <template #leading><UiIcon name="back" /></template>
            {{ t('onboarding.return') }}
        </UiButton>
    </div>
</template>
