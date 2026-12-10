<script setup>
import UiAlert from './UiAlert.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import { useAuthStore } from '@/stores/auth';

const auth = useAuthStore();
</script>

<template>
  <UiAlert v-if="auth.generalError" variant="danger" :message="auth.generalError" announce data-test="general-error" />
  <div v-else-if="Object.keys(auth.errors).length" data-test="field-errors">
    <FormErrorSummary :errors="auth.errors" focus-on-error />
  </div>
</template>
