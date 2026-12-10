<script setup lang="ts">
import { computed } from 'vue';
import FormField from '@/components/forms/FormField.vue';
import FormPasswordInput from '@/components/forms/FormPasswordInput.vue';
import UiProgress from '@/components/feedback/UiProgress.vue';
import { useLanguageStore } from '@/stores/language';

const props = defineProps<{
    label: string;
    confirmationLabel: string;
    error?: string | string[];
    confirmationError?: string | string[];
}>();
const password = defineModel<string>('password', { required: true });
const confirmation = defineModel<string>('confirmation', { required: true });
const { text: t } = useLanguageStore();
const length = computed(() => [...password.value].length);
const strength = computed(() => length.value < 12 ? t('auth.password.strength.short')
    : length.value < 20 ? t('auth.password.strength.minimum') : t('auth.password.strength.long'));
const mismatch = computed(() => props.confirmationError ?? (confirmation.value !== '' && confirmation.value !== password.value
    ? t('auth.password.confirmationMismatch') : undefined));
</script>

<template>
  <FormField id="password" name="password" :label="label" :description="t('auth.passwordHint')" :error="error" required>
    <FormPasswordInput v-model="password" minlength="12" maxlength="1024" autocomplete="new-password" />
  </FormField>
  <div v-if="length" class="grid gap-1">
    <UiProgress :value="length" :max="20" :label="t('auth.password.strength.label')" size="sm" />
    <p class="text-sm text-muted" role="status">{{ strength }}</p>
  </div>
  <FormField id="password_confirmation" name="password_confirmation" :label="confirmationLabel" :error="mismatch" required>
    <FormPasswordInput v-model="confirmation" minlength="12" maxlength="1024" autocomplete="new-password" />
  </FormField>
</template>
