<script setup>
import EditorFields from '@/components/candidates/EditorFields.vue';
import { portfolioFields } from './editorFields';

const model = defineModel({ type: Object, required: true });
</script>

<template>
    <EditorFields v-model="model" :fields="portfolioFields" />
</template>
