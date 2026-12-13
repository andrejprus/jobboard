<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { useLanguageStore } from '@/stores/language';

defineProps<{ codes: string[] }>();
defineEmits<{ dismiss: [] }>();
const { text: t } = useLanguageStore();
</script>

<template>
    <div class="grid gap-3">
      <UiHeading id="factor-recovery-heading" as="h3" tabindex="-1">{{ t('auth.factor.recoveryTitle') }}</UiHeading>
      <p class="text-sm text-secondary">{{ t('auth.factor.recoveryHint') }}</p>
      <ul class="grid gap-2" role="list">
        <li v-for="code in codes" :key="code" class="wrap-anywhere font-mono text-sm" data-test="factor-recovery-code">{{ code }}</li>
      </ul>
      <UiButton icon="confirm" variant="secondary" class="justify-self-start" @click="$emit('dismiss')">{{ t('auth.factor.done') }}</UiButton>
    </div>
</template>
