<script setup lang="ts">
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import { defineAsyncComponent, ref } from 'vue';
import { useLanguageStore } from '@/stores/language';

const FieldActionsEditor = defineAsyncComponent(() => import('../components/FieldActionsEditor.vue'));
const { text: uiText } = useLanguageStore();
const candidate = defineModel<Record<string, unknown>>('candidate', { required: true });
const job = defineModel<Record<string, unknown>>('job', { required: true });
defineProps<{
    headlineClearable: boolean;
    headlineLabel: string;
    busy: boolean;
    candidateError?: string | string[];
    jobError?: string | string[];
}>();
const jobActionsOpen = ref(false);

function onToggle(event: Event) {
    if (event.currentTarget instanceof HTMLDetailsElement) jobActionsOpen.value = event.currentTarget.open;
}
</script>

<template>
  <FieldActionsEditor v-model="candidate" :headline-clearable="headlineClearable"
    :headline-label="headlineLabel" :busy="busy" :error="candidateError" />
  <UiDisclosure class="ui-surface p-4" @toggle="onToggle" summary-class="cursor-pointer font-semibold" :summary="uiText('admin.settings.jobFieldActions')">
    <FieldActionsEditor v-if="jobActionsOpen" v-model="job" job :busy="busy" :error="jobError" />
  </UiDisclosure>
</template>
