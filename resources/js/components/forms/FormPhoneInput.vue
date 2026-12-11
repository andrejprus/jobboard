<script setup>
import { defineAsyncComponent, nextTick, ref } from 'vue';
import { useGeographyLabels } from '@/modules/geography/labels';
import { fieldProps, useFormControl } from './formContext';
import { withCallingCode } from './phoneValue';
import InputActionButton from './lazyInputActionButton';
import FormInput from './FormInput.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps(fieldProps);
const model = defineModel();
const input = ref(null);
const chooser = ref(false);
const { locked } = useFormControl(props);
const { text: t } = useGeographyLabels();
const FormPhoneCountries = defineAsyncComponent(() => import('./FormPhoneCountries.vue'));

async function select(code, availableCodes) {
    model.value = withCallingCode(model.value, code, availableCodes);
    chooser.value = false;
    await nextTick();
    input.value?.focus();
}
</script>

<template>
    <FormInput ref="input" v-model="model" autocomplete="tel" inputmode="tel" v-bind="{ ...$attrs, ...$props }" type="tel">
        <template v-if="$slots.prefix" #prefix><slot name="prefix" /></template>
        <template v-if="$slots.suffix" #suffix><slot name="suffix" /></template>
        <template #actions>
            <InputActionButton v-if="!locked" action="select_country_code" :label="t('phone')" aria-haspopup="dialog" @click="chooser = true" />
        </template>
    </FormInput>
    <FormPhoneCountries v-if="chooser && !locked" @close="chooser = false" @select="select" />
</template>
