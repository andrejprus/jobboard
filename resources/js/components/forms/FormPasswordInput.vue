<script setup>
import { useLanguageStore } from '@/stores/language';
import { ref, watch } from 'vue';
import { fieldProps, useFormControl } from './formContext';
import FormInput from './FormInput.vue';
import UiIcon from '../icons/UiIcon.vue';
import InputActionButton from './InputActionButton.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    ...fieldProps,
    showLabel: String,
    hideLabel: String,
});
const model = defineModel();
const visible = ref(false);
const { text: t } = useLanguageStore();
const control = useFormControl(props);
const { id, locked } = control;
watch(locked, (value) => { if (value) visible.value = false; });
</script>

<template>
    <FormInput v-model="model" autocomplete="current-password" v-bind="{ ...$attrs, ...control.attributes($attrs) }"
        :id="id" :type="visible ? 'text' : 'password'" autocapitalize="none" autocorrect="off" :spellcheck="false">
        <template #leading><span class="form-affix" aria-hidden="true"><UiIcon name="password" size="button" /></span></template>
        <template #actions>
            <InputActionButton :action="visible ? 'conceal' : 'reveal'" :disabled="locked" :aria-controls="id"
                :aria-pressed="visible" :label="visible ? hideLabel ?? t('auth.hidePassword') : showLabel ?? t('auth.showPassword')"
                keep-focus @click="visible = !visible" />
        </template>
    </FormInput>
</template>
