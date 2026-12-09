<script setup>
import { computed, inject } from 'vue';
import { formFieldKey } from './formContext';

const props = defineProps({ id: String, messages: [String, Array] });
const field = inject(formFieldKey, null);
const messages = computed(() => Array.isArray(props.messages) ? props.messages.filter(Boolean) : props.messages ? [props.messages] : []);
</script>

<template>
    <div v-if="messages.length || $slots.default" :id="id || field?.errorId.value" class="form-error" role="alert">
        <slot>
            <p v-if="messages.length === 1">{{ messages[0] }}</p>
            <ul v-else class="list-disc ps-4"><li v-for="(message, index) in messages" :key="index">{{ message }}</li></ul>
        </slot>
    </div>
</template>
