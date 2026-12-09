<script setup>
import { inject } from 'vue';
import { formFieldKey } from './formContext';

defineProps({ id: String });
const field = inject(formFieldKey, null);
</script>

<template>
    <p :id="id || field?.descriptionId.value" class="form-description"><slot /></p>
</template>
