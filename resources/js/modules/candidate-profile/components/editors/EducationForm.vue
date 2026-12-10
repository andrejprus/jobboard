<script setup lang="ts">
import EditorFields from '@/components/candidates/EditorFields.vue';
import type { CandidateEducationDetails } from '@/types/openapi.generated';
import { educationFields } from './editorFields';

const model = defineModel<CandidateEducationDetails>({ required: true });
</script>

<template>
    <EditorFields v-model="model" :fields="educationFields" />
</template>
