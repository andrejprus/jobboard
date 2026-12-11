<script setup>
import FormCheckbox from './FormCheckbox.vue';

defineOptions({ inheritAttrs: false });
const model = defineModel({ type: Boolean, default: false });
</script>

<template>
    <FormCheckbox icon="settings" v-model="model" v-bind="$attrs" switch>
        <template v-if="$slots.default" #default><slot /></template>
    </FormCheckbox>
</template>
