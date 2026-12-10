<script setup>
import EditorFields from '@/components/candidates/EditorFields.vue';
import { experienceFields } from './editorFields';

const model = defineModel({ type: Object, required: true });
defineProps({
    errors: { type: Object, default: () => ({}) },
    skills: { type: Array, default: () => [] },
    busy: Boolean,
});
</script>

<template>
    <EditorFields v-model="model" :fields="experienceFields" :errors="errors" :skills="skills" :busy="busy" />
</template>
