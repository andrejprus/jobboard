<script setup lang="ts">
import { computed, nextTick, onScopeDispose, ref, watch } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import UiPagination from '@/components/navigation/UiPagination.vue';
import { formatDate } from '@/localization/format';
import { errorMessage } from '@/localization/apiErrors';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import type { AccountResponse } from '@/types/openapi.generated';
import { listContactMessages, resolveContactMessage } from '../api';

const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;
const status = ref<'open' | 'resolved'>('open');
const page = ref(1);
const statusOptions = computed(() => [
    { value: 'open', label: t('enums.contact_message_status.open.label') },
    { value: 'resolved', label: t('enums.contact_message_status.resolved.label') },
]);
const dateOptions = { dateStyle: 'medium', timeStyle: 'short' } as const;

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
const notice = ref<HTMLElement | null>(null);
const abort = new AbortController();
onScopeDispose(() => abort.abort());

async function resolve(id: number) {
    if (saving.value !== null) return;
    saving.value = id;
    result.value = '';
    failure.value = '';
    try {
        await resolveContactMessage(id, { signal: abort.signal });
        if (abort.signal.aborted) return;
        result.value = t('admin.contact.resolveSuccess');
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
  <section class="space-y-5">
    <PageHeader :title="t('navigation.admin.contact-messages')" :description="t('admin.contact.description')" />
    <FormField icon="verification" class="max-w-xs" :label="t('common.ui.status')" :disabled="saving !== null">
      <FormSelect v-model="status" :options="statusOptions" />
    </FormField>
    <div v-if="result" ref="notice" tabindex="-1">
      <UiAlert variant="success" :message="result" announce />
    </div>
    <UiAlert v-if="failure" variant="danger" :message="failure" announce />
    <StateBlock v-if="error" state="error" :message="errorMessage(error)" :action-label="t('common.retry')" @action="refetch()" />
    <StateBlock v-else-if="isPending" state="loading" />
    <StateBlock v-else-if="!data?.data.length" :title="t(status === 'open' ? 'admin.contact.emptyOpen' : 'admin.contact.emptyResolved')" />
    <ul v-else role="list" class="space-y-4" :aria-busy="isFetching || undefined">
      <li v-for="row in data.data" :key="row.id" class="min-w-0">
        <UiCard as="article" class="wrap-anywhere">
          <div class="space-y-4">
            <header class="flex flex-wrap items-start justify-between gap-3">
              <div class="ui-section-flow min-w-0 flex-1">
                <UiHeading as="h2" size="sm">{{ row.subject || row.name }}</UiHeading>
                <div class="space-y-1 text-sm text-secondary">
                  <p v-if="row.subject">{{ row.name }}</p>
                  <p>{{ row.email }}</p>
                  <p v-if="row.category">{{ t(`enums.contact_message_category.${row.category}.label`) }}</p>
                </div>
              </div>
              <time v-if="row.created_at" :datetime="row.created_at" class="text-sm text-muted">
                {{ formatDate(row.created_at, dateOptions, language.current) }}
              </time>
            </header>
            <p class="whitespace-pre-wrap">{{ row.message }}</p>
            <p v-if="row.resolved_at" class="text-sm text-secondary">
              {{ t('enums.contact_message_status.resolved.label') }} · <time :datetime="row.resolved_at">{{ formatDate(row.resolved_at, dateOptions, language.current) }}</time>
            </p>
            <UiButton icon="confirm" v-else variant="secondary" :disabled="saving !== null && saving !== row.id" :loading="saving === row.id"
              :loading-label="t('components.loading')" @click="resolve(row.id)">{{ t('admin.contact.resolve') }}</UiButton>
          </div>
        </UiCard>
      </li>
    </ul>
    <UiPagination v-if="data" v-model:page="page" :last-page="data.meta.last_page" :loading="isFetching"
      :disabled="saving !== null" size="md" compact />
  </section>
</template>
