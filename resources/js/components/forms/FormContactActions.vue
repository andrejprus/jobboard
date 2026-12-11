<script setup>
import { computed } from 'vue';
import FormCopyAction from './FormCopyAction.vue';
import InputActionButton from './InputActionButton.vue';
import { safeWebUrl } from './safeWebUrl';
import { safePhoneUri } from './phoneValue';

const props = defineProps({ value: String, type: String });
const address = computed(() => props.type === 'url' ? safeWebUrl(props.value) : null);
const phone = computed(() => props.type === 'tel' ? safePhoneUri(props.value) : undefined);
const canCopy = computed(() => props.type === 'url' ? Boolean(address.value) : Boolean(props.value?.trim()));
</script>

<template>
    <FormCopyAction v-if="canCopy" :value="value.trim()" />
    <InputActionButton v-if="address" action="open_external" :href="address" target="_blank" rel="noopener noreferrer" />
    <InputActionButton v-if="phone" action="call" :href="phone" />
</template>
