<script setup lang="ts">
import { computed } from 'vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import { formatDate } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import type { PlatformContentRevision } from '@/types/openapi.generated';

const faqLocale = defineModel<string>({ required: true });
defineProps<{
    revision: PlatformContentRevision | null;
    busy: boolean;
    loading: boolean;
    loadError?: string;
    editError?: string;
    reload: () => Promise<unknown>;
    edit: () => Promise<void>;
}>();
const language = useLanguageStore();
const { text: uiText } = language;
const faqLocales = computed(() => language.languages.map((item) => ({ value: item.code, label: item.native_name ?? item.name })));
</script>

<template>
  <UiCard variant="surface" class="grid gap-4 p-4 sm:p-5">
    <FormField icon="languages" id="faq-language" :label="uiText('candidate.settings.language')" :disabled="busy" class="max-w-xs" required>
      <FormSelect v-model="faqLocale" flag-kind="language" :options="faqLocales" />
    </FormField>
    <UiLoadingState v-if="loading" :label="uiText('common.ui.loading')" />
    <template v-else-if="loadError">
      <UiAlert variant="danger" :message="loadError" announce />
      <UiButton icon="refresh" variant="secondary" class="justify-self-start" @click="reload">{{ uiText('jobs.search.retry') }}</UiButton>
    </template>
    <template v-else>
      <p v-if="revision" class="text-secondary">{{ uiText(`enums.translation_status.${revision.status}.label`) }}</p>
      <p v-else class="text-secondary">{{ uiText('admin.faq.starter') }}</p>
      <time v-if="revision?.published_at" :datetime="revision.published_at" class="text-sm text-secondary">
        {{ formatDate(revision.published_at, { dateStyle: 'medium' }, language.current) }}
      </time>
      <UiAlert v-if="editError" variant="danger" :message="editError" announce />
      <UiButton icon="edit" class="justify-self-start" :loading="busy" :loading-label="uiText('components.loading')" @click="edit">{{ uiText('admin.faq.edit') }}</UiButton>
    </template>
  </UiCard>
</template>
