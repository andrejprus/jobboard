<script setup lang="ts">
import { computed, defineAsyncComponent, ref, useId, watch } from 'vue';
import SettingsSection from '@/components/layouts/SettingsSection.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import ThemePreview from '../theme/ThemePreview.vue';

const ThemePlayground = defineAsyncComponent(() => import('../theme/ThemePlayground.vue'));
const { text: t } = useLanguageStore();
const { previewId } = defineProps<{ previewId: string }>();
const previewSample = defineModel<string>('sample', { required: true });
const publishedPreviewId = useId();
const previews = [{ id: previewId, published: false }, { id: publishedPreviewId, published: true }];
const compare = ref(false);
const previewKeyword = ref('');
const previewSize = ref<'desktop' | 'tablet' | 'phone'>('desktop');
const previewState = ref<'ready' | 'loading' | 'empty' | 'error' | 'disabled' | 'selected'>('ready');
const playgroundKeyword = ref('');
const playgroundStatus = ref('');
const playgroundSelection = ref<number[] | null>(null);
watch(previewState, () => { playgroundSelection.value = null; });
const sampleOptions = computed(() => [
    { value: 'search', label: t('platform_theme.playground.search') },
    { value: 'components', label: t('platform_theme.playground.components') },
]);
const sizeOptions = computed(() => [
    { value: 'desktop', label: t('jobs.editor.preview.desktop') },
    { value: 'tablet', label: t('jobs.editor.preview.tablet') },
    { value: 'phone', label: t('jobs.editor.preview.phone') },
]);
const stateOptions = computed(() => [
    { value: 'ready', label: t('platform_theme.playground.ready') },
    { value: 'loading', label: t('platform_theme.playground.loading') },
    { value: 'empty', label: t('platform_theme.playground.empty') },
    { value: 'error', label: t('platform_theme.playground.error') },
    { value: 'disabled', label: t('platform_theme.playground.disabled') },
    { value: 'selected', label: t('platform_theme.playground.selected') },
]);
</script>

<template>
  <SettingsSection class="min-w-0" :class="{ '2xl:col-span-2': previewSample === 'components' }" :title="t('platform_theme.preview')">
    <div class="grid gap-3 sm:grid-cols-2">
      <FormField icon="edit" :label="t('platform_theme.playground.sample')">
        <FormSelect v-model="previewSample" :options="sampleOptions" :clearable="false" />
      </FormField>
      <UiButton class="justify-self-start self-end" type="button" variant="secondary" icon="comparison"
        :aria-expanded="compare" :aria-controls="publishedPreviewId" @click="compare = !compare">
        {{ t('platform_theme.compare_published') }}
      </UiButton>
      <template v-if="previewSample === 'components'">
        <FormField icon="layout" :label="t('jobs.editor.preview.width')">
          <FormSelect v-model="previewSize" :options="sizeOptions" :clearable="false" />
        </FormField>
        <FormField icon="verification" :label="t('platform_theme.playground.state')">
          <FormSelect v-model="previewState" :options="stateOptions" :clearable="false" />
        </FormField>
      </template>
    </div>
    <ThemePreview v-for="preview in previews" v-show="!preview.published || compare" :id="preview.id" :key="preview.id"
      v-model="previewKeyword" :published="preview.published" :size="previewSample === 'components' ? previewSize : 'desktop'">
      <template v-if="previewSample === 'components'" #default>
        <ThemePlayground v-model:keyword="playgroundKeyword" v-model:status="playgroundStatus"
          v-model:selection="playgroundSelection" :size="previewSize" :state="previewState" @retry="previewState = 'ready'" />
      </template>
    </ThemePreview>
  </SettingsSection>
</template>
