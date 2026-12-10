<script setup>
import { ref, watch } from 'vue';
import { FormTextarea } from '@/components/forms';
import { lines } from '@/modules/jobs/schemas/jobFormFields';

const model = defineModel({ type: Array, default: () => [] });
const raw = ref(model.value.join('\n'));

watch(model, (value) => {
    if (JSON.stringify(lines(raw.value)) !== JSON.stringify(value)) raw.value = value.join('\n');
});

function update(value) {
    raw.value = value;
    model.value = lines(value);
}
</script>

<template>
  <FormTextarea :model-value="raw" rows="4" @update:model-value="update" />
</template>
