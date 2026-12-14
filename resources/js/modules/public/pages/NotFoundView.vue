<script setup>
import { useBreadcrumbs } from '@/components/navigation/pageBreadcrumbs';
import { useLanguageStore } from '@/stores/language';
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import UiRegion from '@/components/layouts/UiRegion.vue';
import RecoveryPanel from '../components/RecoveryPanel.vue';
import { initialForbiddenPath } from '@/router';

const route = useRoute();
const forbidden = computed(() => route.path === initialForbiddenPath);
const { text: t } = useLanguageStore();
useBreadcrumbs(() => ({
    items: [{ label: t(forbidden.value ? 'errors.workspaceUnavailable' : 'errors.notFound.title'), icon: forbidden.value ? 'blocked' : 'error' }],
}));
</script>

<template>
  <UiRegion class="recovery-shell">
    <RecoveryPanel :forbidden="forbidden" />
  </UiRegion>
</template>
