<script setup>
import { ref } from 'vue';
import OperationNotice from './OperationNotice.vue';
import WorkspaceStatus from './WorkspaceStatus.vue';
import { employerApi } from '../api';
import { field, formatDate, panel, secondaryButton, useOperation, useWorkspaceData } from '../workspace';

const props = defineProps({ companyId: { type: Number, required: true } });
const path = () => `/companies/${props.companyId}/verification-documents`;
const { data, loading, error, load } = useWorkspaceData(path);
const { saving, notice, problem, submit } = useOperation();
const input = ref(null);

function upload() {
    submit(async () => {
        const document = input.value?.files[0];
        if (!document) return;
        const payload = new FormData();
        payload.append('document', document);
        await employerApi.post(path(), payload);
        input.value.value = '';
        await load();
    }, 'Verification document submitted.');
}
</script>

<template>
  <section :class="panel" class="max-w-4xl space-y-3">
    <h2 class="font-semibold">Verification documents</h2>
    <WorkspaceStatus :loading="loading" :error="error" @retry="load">
      <ul v-if="data?.length" class="divide-y divide-gray-100 text-sm">
        <li v-for="document in data" :key="document.id" class="flex flex-wrap justify-between gap-2 py-2">
          <span>{{ document.name }}</span><span class="text-gray-500">{{ formatDate(document.created_at) }}</span>
        </li>
      </ul>
      <p v-else class="text-sm text-gray-600">No documents submitted.</p>
    </WorkspaceStatus>
    <form class="space-y-2" @submit.prevent="upload">
      <label class="block max-w-lg space-y-1 text-sm">
        <span>Upload document (PDF, JPEG or PNG up to 8 MB)</span>
        <input ref="input" type="file" accept=".pdf,.jpeg,.jpg,.png" required :class="field">
      </label>
      <OperationNotice :notice="notice" :problem="problem" />
      <button type="submit" :class="secondaryButton" :disabled="saving">Upload file</button>
    </form>
  </section>
</template>
