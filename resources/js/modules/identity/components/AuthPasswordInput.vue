<script setup>
import { useLanguageStore } from '@/stores/language';
import { ref } from 'vue';
import FormInput from '@/components/forms/FormInput.vue';

defineOptions({ inheritAttrs: false });
const visible = ref(false);
const model = defineModel();

const { text: t } = useLanguageStore();
</script>

<template>
  <div class="flex items-center gap-2">
    <div class="min-w-0 flex-1">
      <FormInput v-model="model" v-bind="$attrs" :type="visible ? 'text' : 'password'" autocapitalize="none" autocorrect="off" :spellcheck="false" />
    </div>
    <button class="form-action shrink-0" type="button" :aria-pressed="visible" @click="visible = !visible">{{ visible ? t('auth.hidePassword') : t('auth.showPassword') }}</button>
  </div>
</template>
