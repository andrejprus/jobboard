<script setup>
import { inject } from 'vue';
import { FieldControl } from 'reka-ui';
import { formFieldKey } from './formContext';

defineProps({ id: String, value: [String, Number] });
const field = inject(formFieldKey, null);
</script>

<template>
    <!-- Auxiliary controls such as a filter inside a picker must not take over the field. -->
    <FieldControl v-if="field && id === field.id.value" :id="id" :model-value="value ?? ''" as-child>
        <slot />
    </FieldControl>
    <slot v-else />
</template>
