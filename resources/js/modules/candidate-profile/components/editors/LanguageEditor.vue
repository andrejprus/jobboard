<script setup lang="ts">
import EditorFields from '@/components/candidates/EditorFields.vue';
import type { CandidateProfessionalLanguageDetails } from '@/types/openapi.generated';
import { languageFields } from './editorFields';

const model = defineModel<CandidateProfessionalLanguageDetails>({ required: true });
</script>

<template>
    <EditorFields v-model="model" :fields="languageFields" />
</template>
