<script setup lang="ts">
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import { formatDate } from '@/localization/format';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import { useLanguageStore } from '@/stores/language';
import type { PlatformContentRevision } from '@/types/openapi.generated';

defineProps<{
    revisions: PlatformContentRevision[];
    currentVersion: number;
    page: number;
    lastPage: number;
    preview: PlatformContentRevision | null;
    busy: boolean;
    dirty: boolean;
    faq: boolean;
    canRestore: boolean;
    restore: (version: number) => Promise<void>;
}>();
defineEmits<{ preview: [revision: PlatformContentRevision]; navigate: [page: number]; translate: [] }>();
const language = useLanguageStore();
const { text: uiText } = language;
</script>

<template>
  <section class="mt-5 space-y-3 border-t border-subtle pt-4">
    <UiDisclosure summary-class="cursor-pointer font-semibold" :summary="uiText('admin.content.history')">
      <ul class="mt-3 space-y-2">
        <li v-for="revision in revisions" :key="revision.version" class="ui-cluster">
          <span>{{ uiText('common.ui.version-value1', undefined, { value1: revision.version }) }} · {{ uiText(`enums.translation_status.${revision.status}.label`) }}</span>
          <time v-if="faq && revision.created_at" :datetime="revision.created_at" class="text-sm text-secondary">
            {{ formatDate(revision.created_at, { dateStyle: 'medium', timeStyle: 'short' }, language.current) }}
          </time>
          <UiButton icon="view" size="sm" variant="ghost" :disabled="busy" @click="$emit('preview', revision)">{{ uiText('common.ui.preview') }}</UiButton>
          <UiButton icon="restore" v-if="revision.version !== currentVersion && canRestore" size="sm" variant="secondary" :disabled="busy || dirty"
            aria-haspopup="dialog" @click="restore(revision.version)">{{ uiText('admin.translations.restoreDraft') }}</UiButton>
        </li>
      </ul>
      <UiPagination :page="page" :last-page="lastPage" :disabled="busy" @update:page="$emit('navigate', $event)" />
    </UiDisclosure>
    <UiButton icon="add" v-if="!faq" variant="ghost" :disabled="dirty || busy" @click="$emit('translate')">{{ uiText('admin.content.addTranslation') }}</UiButton>
    <article v-if="preview" :lang="preview.locale" dir="auto" class="space-y-2 rounded-lg border border-subtle p-4">
      <UiHeading as="h3" size="sm">{{ preview.title }}</UiHeading>
      <RichTextContent :value="preview.body_document ?? preview.body" />
    </article>
  </section>
</template>
