<script setup lang="ts">
import { ref, watch } from 'vue';
import FormTextarea from './FormTextarea.vue';

const model = defineModel<string[]>({ default: () => [] });
const raw = ref(model.value.join('\n'));
const lines = (value: string) => value.split(/\r?\n/u).map((line) => line.trim()).filter(Boolean);

watch(model, (value) => {
    if (JSON.stringify(lines(raw.value)) !== JSON.stringify(value)) raw.value = value.join('\n');
});

function update(value: string) {
    raw.value = value;
    model.value = lines(value);
}
</script>

<template>
  <FormTextarea :model-value="raw" rows="4" @update:model-value="update" />
</template>
