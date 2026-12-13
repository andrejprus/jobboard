<script setup>
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import UiRegion from '@/components/layouts/UiRegion.vue';
import RecoveryPanel from '../components/RecoveryPanel.vue';
import { initialForbiddenPath } from '@/router';

const route = useRoute();
const forbidden = computed(() => route.path === initialForbiddenPath);
</script>

<template>
  <UiRegion class="recovery-shell">
    <RecoveryPanel :forbidden="forbidden" />
  </UiRegion>
</template>
