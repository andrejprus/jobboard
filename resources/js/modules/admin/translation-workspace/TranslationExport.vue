<script setup lang="ts">
import UiForm from '@/components/forms/UiForm.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { computed, onScopeDispose, ref, useId } from 'vue';
import { useLanguageStore } from '@/stores/language';
import { errorMessage } from '@/localization/apiErrors';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import { download } from '../download';
import { workspaceApi } from './api';
import { availableFormat, formatOptions, jsonFormat } from './exchange';
import type { WorkspaceFormat } from './exchange';

const props = defineProps<{ locale: string; groups: string[] }>();
const emit = defineEmits<{ close: [] }>();
const formId = useId();
const { text: t } = useLanguageStore();
const format = ref<WorkspaceFormat>(jsonFormat);
const group = ref('');
const groupOptions = computed(() => [
    { value: '', label: t('admin.translations.allGroups') },
    ...props.groups.map((value) => ({ value, label: value })),
]);
const busy = ref(false);
const failure = ref('');
const cancellation = new AbortController();

function changeFormat(value: unknown) {
    if (availableFormat(value)) format.value = value;
}

async function run() {
    if (busy.value) return;
    busy.value = true;
    failure.value = '';
    const code = props.locale;
    const type = format.value;
    const options = { signal: cancellation.signal };
    try {
        if (type === jsonFormat) {
            const { data } = await workspaceApi.published(code, options);
            if (cancellation.signal.aborted) return;
            const file = new Blob([JSON.stringify(data.entries, null, 2)], { type: 'application/json' });
            download(file, `${code}-v${data.version}.json`);
        } else {
            const file = await workspaceApi.exportFile(code, type, group.value, options);
            if (cancellation.signal.aborted) return;
            download(file, `translations-${code}.${type}`);
        }
        emit('close');
    } catch (problem) {
        if (!cancellation.signal.aborted) failure.value = errorMessage(problem);
    } finally {
        busy.value = false;
    }
}

onScopeDispose(() => cancellation.abort());
</script>

<template>
  <UiModal open scrollable editor-icon="export" :busy="busy" :title="t('admin.translations.export')" @close="$emit('close')">
    <div class="space-y-4">
      <p class="text-sm text-secondary"><UiFlagLabel :locale="locale" /></p>
      <UiForm :id="formId" :validation-route="format === jsonFormat ? 'audience.admin.translation-workspace.export' : 'audience.admin.translation-workspace.exchange.export'" class="ui-editor-form" @submit="run">
        <FormField name="format" icon="file" id="translation-export-format" :label="t('admin.translations.fileFormat')" :disabled="busy">
          <FormSelect :model-value="format" :options="formatOptions" @update:model-value="changeFormat" />
        </FormField>
        <FormField name="group" icon="category" v-if="format !== jsonFormat" id="translation-export-group" :label="t('admin.translations.group')" :disabled="busy">
          <FormSelect v-model="group" :options="groupOptions" />
        </FormField>
        <UiAlert v-if="failure" variant="danger" :message="failure" announce />
      </UiForm>
    </div>
    <template #footer>
      <UiButton icon="close" variant="secondary" :disabled="busy" @click="$emit('close')">{{ t('editor.cancel') }}</UiButton>
      <UiButton icon="download" type="submit" :form="formId" :loading="busy">{{ t('common.ui.download') }}</UiButton>
    </template>
  </UiModal>
</template>
