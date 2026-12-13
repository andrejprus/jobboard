<script setup lang="ts">
import LpkCodes from '@/components/jobs/LpkCodes.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';

defineProps<{ code: string; sodraCode?: string | null }>();
const { text: t } = useLanguageStore();
</script>

<template>
  <LpkCodes v-if="sodraCode" :code="code" :sodra-code="sodraCode" class="font-semibold sm:col-span-2" />
  <p class="flex items-center gap-2 text-secondary sm:col-span-2">
    <UiIcon name="password" class="shrink-0" />{{ t('admin.references.lpkImmutable') }}
  </p>
</template>
