<script setup lang="ts">
import EditorFields from '@/components/candidates/EditorFields.vue';
import type { CandidateCertificationDetails } from '@/types/openapi.generated';
import { certificateFields } from './editorFields';

const model = defineModel<CandidateCertificationDetails & { certificate_file?: File | null }>({ required: true });
</script>

<template>
    <EditorFields v-model="model" :fields="certificateFields" />
</template>
