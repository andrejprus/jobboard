<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { computed, onScopeDispose, ref, shallowRef, watch } from 'vue';
import { TranslationExchangeFormat } from '@/generated/enums';
import { useLanguageStore } from '@/stores/language';
import { errorMessage } from '@/localization/apiErrors';
import { formatNumber } from '@/localization/format';
import FormField from '@/components/forms/FormField.vue';
import FormFileUpload from '@/components/forms/FormFileUpload.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiProgress from '@/components/feedback/UiProgress.vue';
import { useUploadProgress } from '@/composables/useUploadProgress';
import UiButton from '@/components/ui/UiButton.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import { workspaceApi } from './api';
import type { ImportResult } from './api';
import { availableFormat, fileTypes, formatOptions, jsonFormat } from './exchange';
import type { WorkspaceFormat } from './exchange';

const props = defineProps<{ locale: string }>();
const emit = defineEmits<{ close: []; imported: [amount: number] }>();
const language = useLanguageStore();
const { text: t } = language;
const content = ref('');
const file = shallowRef<File | null>(null);
const format = ref<WorkspaceFormat>(jsonFormat);
const keyColumn = ref('');
const textColumn = ref('');
const action = ref<'validate' | 'import' | null>(null);
const busy = computed(() => action.value !== null);
const uploadProgress = useUploadProgress();
const result = ref<ImportResult | null>(null);
const failure = ref('');
const cancellation = new AbortController();
const maxFileBytes = 2 * 1024 * 1024;
const maxEntries = 200;
const isCsv = computed(() => format.value === TranslationExchangeFormat.Csv);
const csvColumns = computed(() => {
    const key = keyColumn.value.trim();
    const text = textColumn.value.trim();
    return isCsv.value && key && text && key !== text ? { keyColumn: key, textColumn: text } : undefined;
});
const hasInput = computed(() => {
    if (format.value === jsonFormat) return Boolean(content.value.trim());
    const mappingStarted = isCsv.value && Boolean(keyColumn.value.trim() || textColumn.value.trim());
    return file.value !== null && (!mappingStarted || csvColumns.value !== undefined);
});

watch([content, file, format, keyColumn, textColumn], () => {
    result.value = null;
    failure.value = '';
}, { flush: 'sync' });

function changeFormat(value: unknown) {
    if (!availableFormat(value)) return;
    format.value = value;
    file.value = null;
    content.value = '';
    keyColumn.value = '';
    textColumn.value = '';
}

async function readFile(selected: unknown) {
    file.value = selected instanceof File ? selected : null;
    if (!(selected instanceof File) || format.value !== jsonFormat) return;
    try {
        const text = await selected.text();
        if (file.value === selected && !cancellation.signal.aborted) content.value = text;
    } catch {
        if (!cancellation.signal.aborted) failure.value = t('admin.languages.readFailed');
    }
}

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
    if (busy.value || !hasInput.value || (!dryRun && (!result.value?.dry_run || result.value.invalid))) return;
    const type = format.value;
    const selectedFile = file.value;
    const entries = type === jsonFormat ? parse(content.value) : null;
    if (type === jsonFormat && !entries) {
        failure.value = t('admin.translations.invalidImport');
        return;
    }
    action.value = dryRun ? 'validate' : 'import';
    failure.value = '';
    try {
        const options = { signal: cancellation.signal };
        const request = entries
            ? workspaceApi.importDrafts(props.locale, entries, dryRun, options)
            : type !== jsonFormat && selectedFile && uploadProgress.send((onUploadProgress) =>
                workspaceApi.importFile(props.locale, type, selectedFile, dryRun, { ...options, onUploadProgress }, csvColumns.value));
        const response = request && await request;
        if (!response) return;
        if (cancellation.signal.aborted) return;
        result.value = response.data;
        if (!dryRun && response.data.imported > 0) emit('imported', response.data.imported);
    } catch (problem) {
        if (!cancellation.signal.aborted) failure.value = errorMessage(problem);
    } finally {
        action.value = null;
    }
}

onScopeDispose(() => cancellation.abort());
</script>

<template>
  <UiModal open size="lg" :busy="busy" :title="t('admin.translations.import')"
    :description="t(format === jsonFormat ? 'admin.translations.importHelp' : 'admin.translations.importFileHelp')" @close="$emit('close')">
    <div class="space-y-4">
      <p class="text-sm text-secondary"><UiFlagLabel :locale="locale"><bdi>{{ locale }}</bdi></UiFlagLabel></p>
      <FormField icon="file" id="translation-import-format" :label="t('admin.translations.fileFormat')" :disabled="busy">
        <FormSelect :model-value="format" :options="formatOptions" @update:model-value="changeFormat" />
      </FormField>
      <FormField icon="languages" id="translation-import-file" :label="t('admin.ui.load-translation-file')" :disabled="busy">
        <FormFileUpload :key="format" :accept="fileTypes[format]" :max-size="maxFileBytes" @update:model-value="readFile" />
      </FormField>
      <template v-if="isCsv">
        <p id="translation-import-csv-help" class="text-sm text-secondary">{{ t('admin.translations.csvColumnHelp') }}</p>
        <UiRegion layout="columns">
          <FormField icon="languages" id="translation-import-key-column" :label="t('admin.translations.csvKeyColumn')" :disabled="busy">
            <FormInput v-model="keyColumn" aria-describedby="translation-import-csv-help" />
          </FormField>
          <FormField icon="document" id="translation-import-text-column" :label="t('admin.translations.csvTextColumn')" :disabled="busy">
            <FormInput v-model="textColumn" aria-describedby="translation-import-csv-help" />
          </FormField>
        </UiRegion>
      </template>
      <FormField icon="languages" v-if="format === jsonFormat" id="translation-import-content" :label="t('admin.ui.translations-json')" :disabled="busy">
        <FormTextarea v-model="content" rows="8" dir="ltr" spellcheck="false" />
      </FormField>
      <UiProgress v-if="uploadProgress.active.value" :value="uploadProgress.percent.value" :label="t('common.ui.upload-a-file')" show-value />
      <UiAlert v-if="failure" variant="danger" :message="failure" announce />
      <div v-if="result" class="space-y-2" role="status">
        <p>{{ t('admin.translations.importResult', undefined, {
            valid: formatNumber(result.valid, undefined, language.current),
            invalid: formatNumber(result.invalid, undefined, language.current),
        }) }}</p>
        <dl v-if="result.invalid" class="space-y-2">
          <div v-for="(messages, key) in result.issues" :key="key" class="wrap-anywhere">
            <dt class="font-medium"><UiIcon name="languages" class="me-1" decorative /> <bdi>{{ key }}</bdi></dt>
            <dd v-for="message in messages" :key="message" class="text-sm text-danger">{{ message }}</dd>
          </div>
        </dl>
      </div>
    </div>
    <template #footer>
      <UiButton icon="close" variant="secondary" :disabled="busy" @click="$emit('close')">{{ t('components.dialog.close') }}</UiButton>
      <UiButton icon="audit" variant="secondary" :loading="action === 'validate' && !uploadProgress.active.value" :disabled="busy || !hasInput" @click="submit(true)">{{ t('admin.translations.validateImport') }}</UiButton>
      <UiButton icon="import" :loading="action === 'import' && !uploadProgress.active.value" :disabled="busy || !result?.dry_run || result.invalid > 0 || !result.valid" @click="submit(false)">{{ t('admin.translations.importDrafts') }}</UiButton>
    </template>
  </UiModal>
</template>
