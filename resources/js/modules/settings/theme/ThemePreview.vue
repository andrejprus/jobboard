<script setup lang="ts">
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import FormField from '@/components/forms/FormField.vue';
import FormSearchInput from '@/components/forms/FormSearchInput.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiText from '@/components/ui/UiText.vue';
import { useLanguageStore } from '@/stores/language';

const props = defineProps<{ published?: boolean; size?: 'desktop' | 'tablet' | 'phone' }>();
const { text: t } = useLanguageStore();
const router = useRouter();
const keyword = defineModel<string>({ required: true });
const searchUrl = computed(() => router.resolve({ name: 'jobs', query: { q: keyword.value.trim() || undefined } }).href);
</script>

<template>
  <div class="min-w-0 space-y-3 rounded-lg border border-subtle bg-canvas p-3 text-strong sm:p-4"
    :data-theme-preview="props.published ? undefined : true"
    :data-test="props.published ? 'theme-preview-published' : 'theme-preview'">
    <p class="text-meta font-semibold text-secondary">{{ props.published ? t('platform_theme.current') : t('platform_theme.draft') }}</p>
    <div class="mx-auto w-full min-w-0" :data-preview-size="props.size"
      :class="{ 'max-w-(--ui-preview-phone-width)': props.size === 'phone', 'max-w-(--ui-preview-tablet-width)': props.size === 'tablet' }">
      <slot>
        <UiCard as="div" class="min-w-0">
          <div class="space-y-4">
            <div class="space-y-2">
              <UiHeading as="p" size="lg" class="wrap-anywhere" :data-test="props.published ? undefined : 'theme-preview-page-heading'">
                {{ t('platform_theme.preview_title') }}
              </UiHeading>
              <UiText tone="secondary" data-test="theme-preview-body-text">{{ t('platform_theme.preview_description') }}</UiText>
            </div>
            <div class="space-y-3 rounded-lg bg-surface-muted p-3">
              <UiHeading as="p" size="md" class="wrap-anywhere" :data-test="props.published ? undefined : 'theme-preview-section-heading'">
                {{ t('platform_theme.preview_note') }}
              </UiHeading>
              <FormField icon="view" :label="t('platform_theme.preview_field')">
                <FormSearchInput v-model="keyword" maxlength="120" />
              </FormField>
              <UiButton :href="searchUrl" target="_blank" rel="noopener" icon="search" data-test="theme-preview-search">
                {{ t('platform_theme.preview_action') }}
              </UiButton>
            </div>
          </div>
        </UiCard>
      </slot>
    </div>
  </div>
</template>
