<script setup lang="ts">
import EditorFields from '@/components/candidates/EditorFields.vue';
import type { CandidateProfessionalSkillDetails } from '@/types/openapi.generated';
import { skillFields } from './editorFields';

const model = defineModel<CandidateProfessionalSkillDetails>({ required: true });
</script>

<template>
    <EditorFields v-model="model" :fields="skillFields" />
</template>
