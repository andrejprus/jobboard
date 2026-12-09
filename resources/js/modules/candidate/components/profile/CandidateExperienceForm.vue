<script setup>
import EditorFields from './EditorFields.vue';
import { experienceFields } from './editorFields';

const model = defineModel({ type: Object, required: true });
</script>

<template>
    <EditorFields v-model="model" :fields="experienceFields" />
</template>
