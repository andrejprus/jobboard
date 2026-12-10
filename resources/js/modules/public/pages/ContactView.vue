<script setup lang="ts">
import { nextTick, onScopeDispose, reactive, ref } from 'vue';
import UiContainer from '@/components/ui/UiContainer.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormEmailInput from '@/components/forms/FormEmailInput.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import { apiValidationErrors } from '@/api/errors';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import { sendContactMessage } from '../api';
import type { ContactMessageRequest } from '@/types/openapi.generated';

const { text: t } = useLanguageStore();
const form = reactive<ContactMessageRequest>({ name: '', email: '', message: '' });
const fields = ref<Record<string, string[]>>({});
const error = ref('');
const sent = ref(false);
const busy = ref(false);
const formElement = ref<HTMLFormElement | null>(null);
const sentAction = ref<{ $el: HTMLElement } | null>(null);
const request = new AbortController();
onScopeDispose(() => request.abort());

async function submit() {
    if (busy.value || sent.value) return;
    busy.value = true;
    fields.value = {};
    error.value = '';

    try {
        await sendContactMessage({ ...form }, { signal: request.signal });
        if (request.signal.aborted) return;
        sent.value = true;
        Object.assign(form, { name: '', email: '', message: '' });
    } catch (failure) {
        if (request.signal.aborted) return;
        fields.value = apiValidationErrors(failure);
        error.value = errorMessage(failure);
    } finally {
        if (!request.signal.aborted) busy.value = false;
    }

    await nextTick();
    if (sent.value) sentAction.value?.$el.focus();
    else formElement.value?.querySelector<HTMLElement>('[aria-invalid="true"], [role="alert"]')?.focus();
}

async function startAgain() {
    sent.value = false;
    await nextTick();
    formElement.value?.querySelector('input')?.focus();
}
</script>

<template>
  <UiContainer as="section" size="sm" class="py-8 sm:py-12" aria-labelledby="contact-title">
    <header class="mb-6 space-y-2">
      <UiHeading as="h1" size="xl" id="contact-title">{{ t('navigation.public.contact') }}</UiHeading>
      <p class="text-secondary">{{ t('public.contact.description') }}</p>
    </header>
    <UiCard as="div">
      <div v-if="sent" class="space-y-4">
        <UiAlert variant="success" :message="t('public.contact.submitted')" announce />
        <UiButton ref="sentAction" variant="secondary" @click="startAgain">{{ t('public.ui.send-another-message') }}</UiButton>
      </div>
      <form v-else ref="formElement" class="space-y-5" :aria-busy="busy || undefined" @submit.prevent="submit">
        <FormField id="contact-name" name="name" :label="t('common.ui.name')" :error="fields.name" :readonly="busy" required>
          <FormInput v-model.trim="form.name" autocomplete="name" maxlength="120" />
        </FormField>
        <FormField id="contact-email" name="email" :label="t('common.email')" :error="fields.email" :readonly="busy" required>
          <FormEmailInput v-model="form.email" maxlength="254" />
        </FormField>
        <FormField id="contact-message" name="message" :label="t('editor.notificationMessage')" :error="fields.message" :readonly="busy" required>
          <FormTextarea v-model="form.message" rows="6" maxlength="4000" />
        </FormField>
        <UiAlert v-if="error" variant="danger" :message="error" tabindex="-1" announce />
        <UiButton type="submit" :loading="busy" :loading-label="t('components.loading')" class="w-full sm:w-auto">
          <template #leading><UiIcon name="email" size="button" /></template>
          {{ t('common.ui.send-message') }}
        </UiButton>
      </form>
    </UiCard>
  </UiContainer>
</template>
