<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import FormCombobox from '@/components/forms/FormCombobox.vue';
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import { useLanguageStore } from '@/stores/language';
import { useAdminQuery } from '../composables/useAdminQuery';
import { faqSlug, readFaq } from '@/modules/public/content/faq';
import { contentRevisions } from '../api';
import { starterFaqDraft } from '../faqDraft';

const props = defineProps<{ locale: string }>();
const language = useLanguageStore();
const { text: t } = language;
const sources = computed(() => language.languages.filter((item) => item.code !== props.locale)
    .map((item) => ({ value: item.code, label: item.native_name ?? item.name })));
const source = ref('');
const selected = ref(0);
const { data: reference, loading, error, load } = useAdminQuery(async (signal: AbortSignal) => {
    const locale = source.value;
    if (!locale) return { data: null };
    const { data } = await contentRevisions(faqSlug, locale, { signal });
    const revision = data.find((item) => item.locale === locale);
    const document = revision ? revision.body_document ?? revision.body : (await starterFaqDraft(locale, signal)).body_document;
    return { data: document };
});
const questions = computed(() => readFaq(reference.value));
const options = computed(() => questions.value?.map(({ question }, value) => ({ value: String(value), label: question })) ?? []);
const row = computed(() => questions.value?.[selected.value]);

watch(source, () => {
    selected.value = 0;
    reference.value = null;
    void load();
});
</script>

<template>
  <UiDisclosure v-if="sources.length" :summary="t('admin.faq.reference')" class="rounded-lg bg-surface-muted p-3">
    <div class="mt-3 grid min-w-0 gap-3">
      <FormField icon="languages" id="faq-source-locale" :label="t('admin.faq.referenceLanguage')">
        <FormSelect v-model="source" :placeholder="t('admin.faq.referenceLanguage')" flag-kind="language" :options="sources" />
      </FormField>
      <UiLoadingState v-if="loading" :label="t('common.ui.loading')" />
      <UiAlert v-else-if="error" :message="error" variant="danger" announce />
      <template v-else-if="row">
        <FormField icon="search" id="faq-source-question" :label="t('admin.faq.reference')">
          <FormCombobox :model-value="String(selected)" :options="options" :clearable="false" :lang="source" @update:model-value="selected = Number($event)" />
        </FormField>
        <div :lang="source" dir="auto" class="space-y-2 wrap-anywhere">
          <p v-if="row.category" class="text-sm text-secondary">{{ row.category }}</p>
          <p class="font-semibold">{{ row.question }}</p>
          <p class="whitespace-pre-line">{{ row.answer }}</p>
        </div>
      </template>
      <RichTextContent v-else-if="reference" :lang="source" :value="reference" />
    </div>
  </UiDisclosure>
</template>
