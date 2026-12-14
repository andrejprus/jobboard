<script setup lang="ts">
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import { useDraftGuard } from '@/composables/useDraftGuard';
import UiRegion from '@/components/layouts/UiRegion.vue';
import { nextTick, onScopeDispose, ref, useTemplateRef, watch } from 'vue';
import { useRoute } from 'vue-router';
import { apiValidationErrors } from '@/api/errors';
import { errorMessage } from '@/localization/apiErrors';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { sendContactMessage } from '../api';
import ContactHelp from '../components/ContactHelp.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { contactCategory } from '../content/support';
import type { AccountResponse, ContactMessageRequest } from '@/types/openapi.generated';
import ContactMessageForm, { type ContactForm } from '../components/ContactMessageForm.vue';
import SupportHeader from '../components/SupportHeader.vue';

const language = useLanguageStore();
const route = useRoute();
const props = defineProps<{ report?: boolean }>();
const { text: t } = language;
const auth = useAuthStore();
const form = ref<ContactForm>(emptyMessage());
watch([() => props.report, () => route.query.category], ([report, category]) => {
    form.value.category = report ? 'content' : contactCategory(category);
});
const fields = ref<Record<string, string[]>>({});
const error = ref('');
const sent = ref(false);
const busy = ref(false);
const { confirmation } = useDraftGuard(
    () => !sent.value && Boolean(form.value.subject.trim() || form.value.message.trim()),
    () => busy.value,
);
const contact = useTemplateRef<InstanceType<typeof ContactMessageForm>>('contact');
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
        const payload: ContactMessageRequest = { ...form.value, form_version: 2, category: form.value.category || undefined };
        await sendContactMessage(payload, { signal: request.signal });
        if (request.signal.aborted) return;
        sent.value = true;
        form.value = emptyMessage();
    } catch (failure) {
        if (request.signal.aborted) return;
        fields.value = apiValidationErrors(failure);
        error.value = errorMessage(failure);
    } finally {
        if (!request.signal.aborted) busy.value = false;
    }

    await nextTick();
    if (sent.value) contact.value?.focusSuccess();
    else contact.value?.focusError();
}

async function startAgain() {
    sent.value = false;
    await nextTick();
    contact.value?.focusStart();
}
</script>

<template>
  <UiRegion as="section" class="policy-page support-page pb-8" aria-labelledby="contact-title">
    <SupportHeader banner heading-id="contact-title" :icon="report ? 'flag' : 'email'"
      :title="t(report ? 'navigation.footer.reportContent' : 'navigation.public.contact')"
      :description="t(report ? 'public.support.reportDescription' : 'public.contact.description')">
      <UiButton :to="{ name: 'help' }" icon="lucide:headset" variant="secondary">{{ t('navigation.footer.helpCenter') }}</UiButton>
    </SupportHeader>
    <UiRegion class="support-layout">
      <ContactMessageForm ref="contact" v-model="form" :busy="busy" :sent="sent" :error="error" :fields="fields"
        @submit="submit" @reset="startAgain" />
      <ContactHelp />
    </UiRegion>
  </UiRegion>
  <UiConfirmDialog v-bind="confirmation" />
</template>
