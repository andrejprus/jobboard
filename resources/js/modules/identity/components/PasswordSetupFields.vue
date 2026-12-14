<script setup lang="ts">
import { computed } from 'vue';
import FormField from '@/components/forms/FormField.vue';
import FormPasswordInput from '@/components/forms/FormPasswordInput.vue';
import UiProgress from '@/components/feedback/UiProgress.vue';
import { useLanguageStore } from '@/stores/language';

defineProps<{
    label: string;
    confirmationLabel: string;
    error?: string | string[];
    confirmationError?: string | string[];
}>();
const password = defineModel<string>('password', { required: true });
const confirmation = defineModel<string>('confirmation', { required: true });
const { text: t } = useLanguageStore();
const length = computed(() => [...password.value].length);
const repeats = computed(() => {
    const phrase = password.value.toLowerCase();
    return phrase.length > 1 && (phrase + phrase).slice(1, -1).includes(phrase);
});
const strength = computed(() => {
    if (length.value < 12) return t('auth.password.strength.short');
    if (repeats.value) return t('auth.password.strength.repeated');
    return length.value < 20 ? t('auth.password.strength.minimum') : t('auth.password.strength.long');
});
const mismatch = computed(() => confirmation.value !== '' && confirmation.value !== password.value
    ? t('auth.password.confirmationMismatch') : undefined);
</script>

<template>
  <FormField icon="password" id="password" name="password" :label="label" :description="t('auth.passwordHint')" :error="error" required>
    <FormPasswordInput v-model="password" :aria-describedby="length ? 'password-strength' : undefined" minlength="12" maxlength="1024" autocomplete="new-password" />
  </FormField>
  <div v-if="length" class="grid gap-1">
    <UiProgress :value="repeats ? Math.min(length, 6) : length" :max="20" :label="t('auth.password.strength.label')" size="sm" />
    <p id="password-strength" class="text-sm text-muted" role="status">{{ strength }}</p>
  </div>
  <FormField icon="password" id="password_confirmation" name="password_confirmation" :label="confirmationLabel" :error="confirmationError" :local-error="mismatch" required>
    <FormPasswordInput v-model="confirmation" minlength="12" maxlength="1024" autocomplete="new-password" />
  </FormField>
</template>
