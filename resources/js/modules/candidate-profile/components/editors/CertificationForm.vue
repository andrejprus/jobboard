<script setup>
import EditorFields from '@/components/candidates/EditorFields.vue';
import { certificateFields } from './editorFields';

const model = defineModel({ type: Object, required: true });
</script>

<template>
    <EditorFields v-model="model" :fields="certificateFields" />
</template>
