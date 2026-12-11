<script setup>
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import { useAuthStore } from '@/stores/auth';

const auth = useAuthStore();
</script>

<template>
  <FormErrorSummary v-if="auth.generalError" :message="auth.generalError" focus-on-error data-test="general-error" />
  <FormErrorSummary v-else :errors="auth.errors" focus-on-error data-test="field-errors" />
</template>
