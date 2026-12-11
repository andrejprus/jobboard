<script setup>
import EditorFields from '@/components/candidates/EditorFields.vue';
import { portfolioFields } from './editorFields';

const emit = defineEmits(['image-ready']);
const model = defineModel({ type: Object, required: true });
</script>

<template>
    <EditorFields v-model="model" :fields="portfolioFields" @image-ready="emit('image-ready', $event)" />
</template>
