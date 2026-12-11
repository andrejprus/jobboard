<script setup lang="ts">
import UiForm from '@/components/forms/UiForm.vue';
import { nextTick, onScopeDispose, reactive, ref, watch } from 'vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiLink from '@/components/ui/UiLink.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormEmailInput from '@/components/forms/FormEmailInput.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import { useRoute } from 'vue-router';
import { apiValidationErrors } from '@/api/errors';
import { errorMessage } from '@/localization/apiErrors';
import { formatNumber } from '@/localization/format';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { sendContactMessage } from '../api';
import ContactHelp from '../components/ContactHelp.vue';
import { contactCategories, contactCategory, type ContactCategory } from '../content/support';
import type { AccountResponse, ContactMessageRequest } from '@/types/openapi.generated';

const language = useLanguageStore();
const route = useRoute();
const props = defineProps<{ report?: boolean }>();
const { text: t } = language;
const auth = useAuthStore();
const messageLimit = 10_000;
type ContactForm = { name: string; email: string; subject: string; message: string; category: ContactCategory | ''; privacy_accepted: boolean; contact_website: string };
const form = reactive<ContactForm>(emptyMessage());
watch([() => props.report, () => route.query.category], ([report, category]) => {
    form.category = report ? 'content' : contactCategory(category);
});
const fields = ref<Record<string, string[]>>({});
const error = ref('');
const sent = ref(false);
const busy = ref(false);
const formElement = ref<HTMLFormElement | null>(null);
const sentAction = ref<{ $el: HTMLElement } | null>(null);
const request = new AbortController();
onScopeDispose(() => request.abort());

function emptyMessage(): ContactForm {
    const account = auth.user as AccountResponse['data'] | null;
    return { name: account?.name ?? '', email: account?.email ?? '', message: '', subject: '',
        category: props.report ? 'content' : contactCategory(route.query.category), privacy_accepted: false, contact_website: '' };
}

async function submit() {
    if (busy.value || sent.value) return;
    busy.value = true;
    fields.value = {};
    error.value = '';

    try {
        const payload: ContactMessageRequest = { ...form, form_version: 2, category: form.category || undefined };
        await sendContactMessage(payload, { signal: request.signal });
        if (request.signal.aborted) return;
        sent.value = true;
        Object.assign(form, emptyMessage());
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
  <section class="space-y-6 py-8 sm:space-y-8 sm:py-12" aria-labelledby="contact-title">
    <header class="flex items-start gap-3 sm:gap-4">
      <span class="grid size-11 shrink-0 place-items-center rounded-lg border border-info-line bg-info-surface text-primary sm:size-14">
        <UiIcon name="email" size="primary" />
      </span>
      <div class="ui-section-flow flex-1">
        <UiHeading as="h1" size="xl" id="contact-title" class="wrap-anywhere">{{ t(report ? 'navigation.footer.reportContent' : 'navigation.public.contact') }}</UiHeading>
        <p class="wrap-anywhere text-secondary">{{ t(report ? 'public.support.reportDescription' : 'public.contact.description') }}</p>
      </div>
    </header>

    <div class="grid items-start gap-4 lg:grid-cols-3 lg:gap-6">
      <UiCard aria-labelledby="contact-form-title" class="min-w-0 lg:col-span-2">
        <div class="grid gap-5">
          <UiHeading as="h2" id="contact-form-title">
            {{ t(sent ? 'public.contact.successTitle' : 'public.contact.formTitle') }}
          </UiHeading>
          <div v-if="sent" class="space-y-4">
            <UiAlert variant="success" :message="t('public.contact.submitted')" announce />
            <UiButton icon="send" ref="sentAction" variant="secondary" @click="startAgain">{{ t('public.ui.send-another-message') }}</UiButton>
          </div>
          <UiForm validation-route="audience.public.contact.store" :validation-values="{ ...form, form_version: 2 }" v-else :ref="el => { formElement = el && '$el' in el ? el.$el : null }" class="space-y-5" :aria-busy="busy || undefined" @submit="submit">
            <div class="grid items-start gap-5 sm:grid-cols-2">
              <FormField icon="profile" id="contact-name" name="name" :label="t('common.ui.name')" :error="fields.name" :readonly="busy" required>
                <FormInput v-model.trim="form.name" autocomplete="name" maxlength="150" />
              </FormField>
              <FormField id="contact-email" name="email" :label="t('common.email')" :error="fields.email" :readonly="busy" required>
                <FormEmailInput v-model="form.email" maxlength="254" aria-describedby="contact-reply-email" />
                <p id="contact-reply-email" class="text-sm text-secondary">{{ t('public.contact.replyEmail') }}</p>
              </FormField>
            </div>
            <FormField id="contact-category" name="category" :label="t('public.support.category')" :error="fields.category" :readonly="busy" required>
              <FormSelect v-model="form.category" :placeholder="t('public.support.selectCategory')"
                :options="contactCategories.map((value) => ({ value, label: t(`enums.contact_message_category.${value}.label`) }))" />
            </FormField>
            <FormField id="contact-subject" name="subject" :label="t('public.support.subject')" :error="fields.subject" :readonly="busy" required>
              <FormInput v-model.trim="form.subject" maxlength="200" />
            </FormField>
            <div class="space-y-2">
              <FormField id="contact-message" name="message" :label="t('editor.notificationMessage')" :description="t('public.contact.messageHint')"
                :error="fields.message" :readonly="busy" required>
                <FormTextarea v-model="form.message" dir="auto" rows="6" minlength="10" :maxlength="messageLimit" aria-describedby="contact-message-count" />
              </FormField>
              <p id="contact-message-count" class="text-end text-sm text-secondary tabular-nums">{{ t('public.contact.characterCount', undefined, {
                count: form.message.length,
                limit: formatNumber(messageLimit, undefined, language.current),
              }) }}</p>
            </div>
            <div hidden>
              <FormInput icon="link" v-model="form.contact_website" autocomplete="off" tabindex="-1" name="contact_website" :clearable="false" />
            </div>
            <UiAlert v-if="error" variant="danger" :message="error" tabindex="-1" announce />
            <div class="space-y-4 border-t border-subtle pt-4">
              <p class="flex items-start gap-2 text-sm text-secondary">
                <UiIcon name="security" class="text-primary" />
                <span class="min-w-0 wrap-anywhere">
                  {{ t('public.contact.privacyHint') }}
                  <UiLink purpose="text" :to="{ name: 'privacy' }">{{ t('navigation.public.privacy') }}</UiLink>
                </span>
              </p>
              <FormField id="contact-privacy" name="privacy_accepted" :error="fields.privacy_accepted" :readonly="busy" required>
                <FormCheckbox icon="security" v-model="form.privacy_accepted" :label="t('public.support.privacyAgreement')" />
              </FormField>
              <UiButton type="submit" :loading="busy" :loading-label="t('components.loading')" class="w-full sm:w-auto">
                <template #leading><UiIcon name="email" size="button" /></template>
                {{ t('common.ui.send-message') }}
              </UiButton>
            </div>
          </UiForm>
        </div>
      </UiCard>

      <ContactHelp class="min-w-0" />
    </div>
  </section>
</template>
