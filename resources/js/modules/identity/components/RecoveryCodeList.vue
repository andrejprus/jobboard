<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import { useLanguageStore } from '@/stores/language';

defineProps<{ codes: string[] }>();
defineEmits<{ dismiss: [] }>();
const { text: t } = useLanguageStore();
</script>

<template>
    <UiRegion as="section" class="security-controls" aria-labelledby="factor-recovery-heading">
      <UiHeading id="factor-recovery-heading" as="h3" tabindex="-1">{{ t('auth.factor.recoveryTitle') }}</UiHeading>
      <UiAlert :message="t('auth.factor.recoveryHint')" />
      <ul class="security-codes text-center font-mono text-sm" dir="ltr" translate="no" role="list">
        <li v-for="code in codes" :key="code" data-test="factor-recovery-code">{{ code }}</li>
      </ul>
      <UiButton icon="confirm" @click="$emit('dismiss')">{{ t('auth.factor.done') }}</UiButton>
    </UiRegion>
</template>
