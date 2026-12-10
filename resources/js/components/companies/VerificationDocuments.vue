<script setup>
import { uploadVerificationDocument } from '@/modules/companies/api';
import { useLanguageStore } from '@/stores/language';
import { ref } from 'vue';
import OperationNotice from '@/components/feedback/OperationNotice.vue';
import WorkspaceStatus from '@/components/feedback/WorkspaceStatus.vue';
import UiProgress from '@/components/feedback/UiProgress.vue';
import { useUploadProgress } from '@/composables/useUploadProgress';
import { FormErrorSummary, FormField, FormFileUpload } from '@/components/forms';
import { formatDate, panel, secondaryButton, useOperation, useWorkspaceData } from '@/composables/employerWorkspace.js';

const props = defineProps({ companyId: { type: Number, required: true } });
const path = () => `/companies/${props.companyId}/verification-documents`;
const { data, loading, error, errorState, load } = useWorkspaceData(path);
const { saving, notice, problem, errors, submit } = useOperation();
const file = ref(null);
const uploadProgress = useUploadProgress();

function upload() {
    submit(async () => {
        const document = file.value;
        if (!document) return;
        const payload = new FormData();
        payload.append('document', document);
        await uploadProgress.send((onUploadProgress) => uploadVerificationDocument(path(), payload, { onUploadProgress }));
        file.value = null;
        await load();
    }, uiText('employer.ui.verification-document-submitted'));
}

const { text: uiText } = useLanguageStore();
</script>

<template>
  <section :class="panel" class="max-w-4xl space-y-3">
    <h2 class="font-semibold">{{ uiText('common.ui.verification-documents') }}</h2>
    <WorkspaceStatus :loading="loading" :error="error" :error-state="errorState" @retry="load">
      <ul v-if="data?.length" class="divide-y divide-subtle text-sm">
        <li v-for="document in data" :key="document.id" class="flex flex-wrap justify-between gap-2 py-2">
          <span>{{ document.name }}</span><span class="text-muted">{{ formatDate(document.created_at) }}</span>
        </li>
      </ul>
      <p v-else class="text-sm text-secondary">{{ uiText('employer.ui.no-documents-submitted') }}</p>
    </WorkspaceStatus>
    <form class="space-y-2" @submit.prevent="upload">
      <FormErrorSummary :errors="errors" focus-on-error />
      <FormField name="document" class="max-w-lg" :label="uiText('common.ui.verification-documents')"
        :description="uiText('employer.verification.fileRequirements')" :loading="saving" :error="errors.document" required>
        <FormFileUpload v-model="file" accept=".pdf,.jpeg,.jpg,.png" />
      </FormField>
      <UiProgress v-if="uploadProgress.active.value" :value="uploadProgress.percent.value" :label="uiText('employer.ui.upload-file')" show-value />
      <OperationNotice :notice="notice" :problem="problem" />
      <button type="submit" :class="secondaryButton" :disabled="saving">{{ uiText('employer.ui.upload-file') }}</button>
    </form>
  </section>
</template>
