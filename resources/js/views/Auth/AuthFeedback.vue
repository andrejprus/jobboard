<script setup>
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import { useAuthStore } from '@/stores/auth';

const auth = useAuthStore();
</script>

<template>
  <div v-if="auth.generalError" class="rounded-md bg-danger-surface p-3 text-sm text-danger" role="alert" data-test="general-error">
    {{ auth.generalError }}
  </div>
  <div v-else-if="Object.keys(auth.errors).length" data-test="field-errors">
    <FormErrorSummary :errors="auth.errors" focus-on-error />
  </div>
</template>
