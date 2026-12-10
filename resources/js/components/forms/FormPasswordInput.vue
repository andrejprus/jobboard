<script setup>
import { useLanguageStore } from '@/stores/language';
import { ref } from 'vue';
import { fieldProps, useFormControl } from './formContext';
import FormInput from './FormInput.vue';
import UiIcon from '../icons/UiIcon.vue';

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
const { id, unavailable } = control;
</script>

<template>
    <div class="form-actions">
        <div class="min-w-0 flex-1">
            <FormInput v-model="model" autocomplete="current-password" v-bind="{ ...$attrs, ...control.attributes($attrs) }"
                :id="id" :type="visible ? 'text' : 'password'" autocapitalize="none" autocorrect="off" :spellcheck="false" />
        </div>
        <button type="button" class="form-action" :disabled="unavailable" :aria-controls="id" :aria-pressed="visible"
            :aria-label="visible ? hideLabel ?? t('auth.hidePassword') : showLabel ?? t('auth.showPassword')"
            @click="visible = !visible">
            <UiIcon :name="visible ? 'hide' : 'view'" size="button" />
        </button>
    </div>
</template>
