<script setup lang="ts">
import { onScopeDispose, ref, watch } from 'vue';
import { useLanguageStore } from '@/stores/language';
import { errorMessage } from '@/localization/apiErrors';
import { formatNumber } from '@/localization/format';
import FormField from '@/components/forms/FormField.vue';
import FormFileUpload from '@/components/forms/FormFileUpload.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import { workspaceApi } from './api';
import type { ImportResult } from './api';

const props = defineProps<{ locale: string }>();
const emit = defineEmits<{ close: []; imported: [amount: number] }>();
const language = useLanguageStore();
const { text: t } = language;
const content = ref('');
const file = ref<File | null>(null);
const busy = ref(false);
const result = ref<ImportResult | null>(null);
const failure = ref('');
const cancellation = new AbortController();
const maxFileBytes = 2_000_000;
const maxEntries = 500;

watch(content, () => {
    result.value = null;
    failure.value = '';
}, { flush: 'sync' });

watch(file, async (selected) => {
    if (!selected) return;
    try {
        const text = await selected.text();
        if (file.value === selected && !cancellation.signal.aborted) content.value = text;
    } catch {
        if (!cancellation.signal.aborted) failure.value = t('admin.languages.readFailed');
    }
});

function parse(source: string): Record<string, string> | null {
    try {
        const data: unknown = JSON.parse(source);
        if (!data || typeof data !== 'object' || Array.isArray(data)) return null;
        const entries = Object.entries(data);
        if (!entries.length || entries.length > maxEntries || entries.some(([, value]) => typeof value !== 'string')) return null;
        return Object.fromEntries(entries) as Record<string, string>;
    } catch {
        return null;
    }
}

async function submit(dryRun: boolean) {
    if (busy.value || (!dryRun && (!result.value?.dry_run || result.value.invalid))) return;
    const entries = parse(content.value);
    if (!entries) {
        failure.value = t('admin.translations.invalidImport');
        return;
    }
    busy.value = true;
    failure.value = '';
    try {
        const response = await workspaceApi.importDrafts(props.locale, entries, dryRun, { signal: cancellation.signal });
        if (cancellation.signal.aborted) return;
        result.value = response.data;
        if (!dryRun && response.data.imported > 0) emit('imported', response.data.imported);
    } catch (problem) {
        if (!cancellation.signal.aborted) failure.value = errorMessage(problem);
    } finally {
        busy.value = false;
    }
}

onScopeDispose(() => cancellation.abort());
</script>

<template>
  <UiModal open size="lg" :busy="busy" :title="t('admin.translations.import')" :description="t('admin.translations.importHelp')" @close="$emit('close')">
    <div class="space-y-4">
      <p class="text-sm text-secondary"><bdi>{{ locale }}</bdi></p>
      <FormField id="translation-import-file" :label="t('admin.ui.load-translation-file')" :disabled="busy">
        <FormFileUpload v-model="file" accept=".json,application/json" :max-size="maxFileBytes" />
      </FormField>
      <FormField id="translation-import-content" :label="t('admin.ui.translations-json')" :disabled="busy">
        <FormTextarea v-model="content" rows="8" dir="ltr" spellcheck="false" />
      </FormField>
      <UiAlert v-if="failure" variant="danger" :message="failure" announce />
      <div v-if="result" class="space-y-2" role="status">
        <p>{{ t('admin.translations.importResult', undefined, {
            valid: formatNumber(result.valid, undefined, language.current),
            invalid: formatNumber(result.invalid, undefined, language.current),
        }) }}</p>
        <dl v-if="result.invalid" class="space-y-2">
          <div v-for="(messages, key) in result.issues" :key="key" class="wrap-anywhere">
            <dt class="font-medium"><bdi>{{ key }}</bdi></dt>
            <dd v-for="message in messages" :key="message" class="text-sm text-danger">{{ message }}</dd>
          </div>
        </dl>
      </div>
    </div>
    <template #footer>
      <UiButton variant="secondary" :disabled="busy" @click="$emit('close')">{{ t('components.dialog.close') }}</UiButton>
      <UiButton variant="secondary" :loading="busy" :disabled="!content.trim()" @click="submit(true)">{{ t('admin.translations.validateImport') }}</UiButton>
      <UiButton :disabled="busy || !result?.dry_run || result.invalid > 0 || !result.valid" @click="submit(false)">{{ t('admin.translations.importDrafts') }}</UiButton>
    </template>
  </UiModal>
</template>
