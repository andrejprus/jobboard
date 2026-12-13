<script setup>
import UiText from '@/components/ui/UiText.vue';
import UiForm from '@/components/forms/UiForm.vue';
import { ref } from 'vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import LegalDocumentView from './LegalDocumentView.vue';

const language = useLanguageStore();
const { text: t } = language;
const remember = ref(language.rememberLanguage);
const saved = ref(null);

function save() {
    saved.value = language.setLanguageMemory(remember.value);
}
</script>

<template>
  <LegalDocumentView slug="cookies" label-key="navigation.footer.cookieSettings">
    <UiForm class="w-full min-w-0 space-y-4 border-t border-subtle pt-5" @submit="save">
      <FormCheckbox icon="languages" v-model="remember" :label="t('public.support.rememberLanguage')" aria-describedby="language-memory-description"
        @update:model-value="saved = null" />
      <UiText inherit id="language-memory-description" class="text-sm text-secondary">{{ t('public.support.rememberDescription') }}</UiText>
      <UiButton icon="save" type="submit">{{ t('public.support.savePreferences') }}</UiButton>
      <UiAlert v-if="saved !== null" :variant="saved ? 'success' : 'warning'"
        :message="t(saved ? 'public.support.preferencesSaved' : 'public.support.preferencesFailed')" announce />
    </UiForm>
    <UiButton icon="privacy" variant="secondary" :to="{ name: 'privacy' }" class="justify-self-start">{{ t('navigation.public.privacy') }}</UiButton>
  </LegalDocumentView>
</template>
