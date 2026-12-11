<script setup>
import FormInput from './FormInput.vue';
import UiIcon from '../icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';

defineOptions({ inheritAttrs: false });
defineProps({ verified: { type: Boolean, default: undefined } });
const model = defineModel();
const { text: t } = useLanguageStore();
</script>

<template>
    <FormInput v-model="model" autocomplete="email" inputmode="email" v-bind="$attrs" type="email">
        <template v-if="$slots.prefix" #prefix><slot name="prefix" /></template>
        <template v-if="$slots.suffix || (model && verified !== undefined)" #suffix>
            <slot name="suffix">
                <UiIcon :name="verified ? 'success' : 'warning'" :color="verified ? 'success' : 'warning'" decorative
                    :title="t(verified ? 'auth.emailVerified' : 'auth.verifyEmail')" size="button" />
                <span class="sr-only">{{ t(verified ? 'auth.emailVerified' : 'auth.verifyEmail') }}</span>
            </slot>
        </template>
    </FormInput>
</template>
