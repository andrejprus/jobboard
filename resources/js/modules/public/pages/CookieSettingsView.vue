<script setup>
import { ref } from 'vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiLink from '@/components/ui/UiLink.vue';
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
    <form class="max-w-2xl space-y-4 border-t border-subtle pt-5" @submit.prevent="save">
      <FormCheckbox v-model="remember" :label="t('public.support.rememberLanguage')" aria-describedby="language-memory-description"
        @update:model-value="saved = null" />
      <p id="language-memory-description" class="text-sm text-secondary">{{ t('public.support.rememberDescription') }}</p>
      <UiButton icon="save" type="submit">{{ t('public.support.savePreferences') }}</UiButton>
      <UiAlert v-if="saved !== null" :variant="saved ? 'success' : 'warning'"
        :message="t(saved ? 'public.support.preferencesSaved' : 'public.support.preferencesFailed')" announce />
    </form>
    <p><UiLink :to="{ name: 'privacy' }">{{ t('navigation.public.privacy') }}</UiLink></p>
  </LegalDocumentView>
</template>
