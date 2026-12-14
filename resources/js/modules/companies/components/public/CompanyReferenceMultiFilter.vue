<script setup lang="ts">
import { computed } from 'vue';
import FormField from '@/components/forms/FormField.vue';
import FormReferenceLookup from '@/components/forms/FormReferenceLookup.vue';
import { fieldIcon } from '@/components/forms/fieldIcons';

defineProps<{ kind: string; label: string; name: string; error?: string[] }>();
const model = defineModel<number[]>({ default: () => [] });
const selection = computed({
    get: () => model.value.map(String),
    set: (values: string[]) => { model.value = values.map(Number); },
});
</script>

<template>
    <FormField :id="'company-filter-' + name" :label="label" :name="name" :icon="fieldIcon(kind)" :error="error">
        <FormReferenceLookup v-model="selection" :kind="kind" multiple />
    </FormField>
</template>
