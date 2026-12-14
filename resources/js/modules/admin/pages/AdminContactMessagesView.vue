<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import ContactMessageList from '../components/ContactMessageList.vue';
import { computed, nextTick, onScopeDispose, ref, useTemplateRef, watch } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import UiPagination from '@/components/navigation/UiPagination.vue';
import { errorMessage } from '@/localization/apiErrors';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import AdminPageHeader from '@/modules/admin/components/AdminPageHeader.vue';
import type { AccountResponse } from '@/types/openapi.generated';
import { listContactMessages, reopenContactMessage, resolveContactMessage } from '../api';

const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;
const status = ref<'open' | 'resolved'>('open');
const page = ref(1);
const statusOptions = computed(() => [
    { value: 'open', label: t('enums.contact_message_status.open.label') },
    { value: 'resolved', label: t('enums.contact_message_status.resolved.label') },
]);
const principal = computed(() => (auth.user as AccountResponse['data'] | null)?.id);
const queryKey = computed(() => ['admin', principal.value, language.current, 'contact-messages', status.value, page.value] as const);
const { data, isFetching, isPending, error, refetch } = useQuery({
    queryKey,
    queryFn: ({ signal, queryKey: [, , , , status, page] }) => listContactMessages({ params: { status, page }, signal }),
    gcTime: 0,
    retry: false,
});
watch(status, () => { page.value = 1; }, { flush: 'sync' });

const saving = ref<number | null>(null);
const result = ref('');
const failure = ref('');
const notice = useTemplateRef<InstanceType<typeof UiRegion>>('notice');
const abort = new AbortController();
onScopeDispose(() => abort.abort());

async function changeStatus(id: number, resolved: boolean) {
    if (saving.value !== null) return;
    saving.value = id;
    result.value = '';
    failure.value = '';
    try {
        const action = resolved ? reopenContactMessage : resolveContactMessage;
        await action(id, { signal: abort.signal });
        if (abort.signal.aborted) return;
        result.value = t(resolved ? 'admin.contact.reopened' : 'admin.contact.resolveSuccess');
        if (page.value > 1 && data.value?.data.length === 1) page.value--;
        else await refetch();
        await nextTick();
        notice.value?.focus();
    } catch (problem) {
        if (!abort.signal.aborted) failure.value = errorMessage(problem);
    } finally {
        if (!abort.signal.aborted) saving.value = null;
    }
}
</script>

<template>
  <UiRegion as="section" class="space-y-5">
    <AdminPageHeader :title="t('navigation.admin.contact-messages')" :description="t('admin.contact.description')" />
    <FormField icon="verification" class="max-w-xs" :label="t('common.ui.status')" :disabled="saving !== null">
      <FormSelect v-model="status" :options="statusOptions" />
    </FormField>
    <UiRegion v-if="result" ref="notice" tabindex="-1">
      <UiAlert variant="success" :message="result" announce />
    </UiRegion>
    <UiAlert v-if="failure" variant="danger" :message="failure" announce />
    <StateBlock v-if="error" state="error" :message="errorMessage(error)" :action-label="t('common.retry')" @action="refetch()" />
    <StateBlock v-else-if="isPending" state="loading" />
    <StateBlock v-else-if="!data?.data.length" :title="t(status === 'open' ? 'admin.contact.emptyOpen' : 'admin.contact.emptyResolved')" />
    <ContactMessageList v-else :messages="data.data" :fetching="isFetching" :saving="saving" :change-status="changeStatus" />
    <UiPagination v-if="data" v-model:page="page" :last-page="data.meta.last_page" :loading="isFetching"
      :disabled="saving !== null" size="md" compact />
  </UiRegion>
</template>
