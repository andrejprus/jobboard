<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, useTemplateRef, shallowRef, watchPostEffect } from 'vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';
import { legalDocuments } from '../nav';
import { accessibilityLink, cookieLink } from '../footerLinks';
import type { loadLegalDocument, PublicPolicy } from '../api';
import LegalDocumentBody from './LegalDocumentBody.vue';

type DocumentEntry = Awaited<ReturnType<typeof loadLegalDocument>>['data']['data'];
const props = defineProps<{
    slug: PublicPolicy; title: string; entry: DocumentEntry | null; loading: boolean; unpublished: boolean;
}>();
defineEmits<{ retry: [] }>();
const { text: t } = useLanguageStore();
const documents = { privacy: legalDocuments[0], terms: legalDocuments[1], cookies: cookieLink, accessibility: accessibilityLink };
const categories = { privacy: 'privacy', terms: 'general', cookies: 'privacy', accessibility: 'accessibility' } as const;
const contact = computed(() => ({ name: 'contact', query: { category: categories[props.slug] } }));
const banner = useTemplateRef<HTMLElement>('banner');
const reader = useTemplateRef<HTMLElement>('reader');
const headings = shallowRef<HTMLElement[]>([]);
const desktop = globalThis.matchMedia?.('(min-width: 64rem)');
const contentsOpen = ref(desktop?.matches ?? false);
const resetContents = () => { contentsOpen.value = desktop?.matches ?? false; };
onMounted(() => desktop?.addEventListener('change', resetContents));
onUnmounted(() => desktop?.removeEventListener('change', resetContents));

// Read the sanitized headings as rendered, including formatted text and repeated titles.
watchPostEffect(() => {
    headings.value = props.entry && reader.value
        ? [...reader.value.querySelectorAll<HTMLElement>('.rich-text :is(h2,h3)')].filter(node => node.textContent?.trim())
        : [];
    resetContents();
});

function syncContents(event: Event) {
    contentsOpen.value = (event.target as HTMLDetailsElement).open;
}

async function goTo(element?: HTMLElement | null) {
    if (!element) return;
    if (!desktop?.matches) contentsOpen.value = false;
    await nextTick();
    element.tabIndex = -1;
    element.focus({ preventScroll: true });
    element.scrollIntoView({ block: 'start' });
}
</script>

<template>
  <header ref="banner" class="policy-banner">
    <div class="policy-title">
      <span class="policy-mark"><UiIcon :name="documents[slug].icon" size="category" /></span>
      <UiHeading as="h1" size="xl" id="legal-document-title" :lang="entry?.locale">{{ title }}</UiHeading>
    </div>
    <UiButton icon="email" :to="contact" variant="secondary">{{ t('navigation.public.contact') }}</UiButton>
  </header>

  <div class="policy-layout">
    <UiDisclosure v-if="headings.length" :open="contentsOpen" class="policy-contents" summary-class="policy-caption"
      :summary="t('public.documents.contents')" @toggle="syncContents">
      <template #summary>
        <UiIcon name="tasks" size="navigation" />
        <span>{{ t('public.documents.contents') }}</span>
        <UiIcon name="expand" size="button" class="ms-auto" />
      </template>
      <nav :aria-label="t('public.documents.contents')" :lang="entry?.locale">
        <UiButton v-for="(node, index) in headings" :key="index" icon="chevron-right" variant="ghost"
          :class="{ 'policy-subheading': node.tagName === 'H3' }" @click="goTo(node)">
          <span>{{ node.textContent }}</span>
        </UiButton>
      </nav>
    </UiDisclosure>

    <div class="policy-reader" ref="reader">
      <LegalDocumentBody :entry="entry" :slug="slug" :loading="loading" :unpublished="unpublished" @retry="$emit('retry')" />
      <slot />
      <div v-if="headings.length" class="policy-end">
        <UiButton icon="lucide:arrow-up" size="sm" variant="ghost" @click="goTo(banner?.querySelector('h1'))">
          {{ t('public.documents.top') }}
        </UiButton>
      </div>
    </div>

    <nav class="policy-directory" aria-labelledby="policy-collection">
      <UiHeading as="h2" size="sm" class="policy-caption" id="policy-collection">
        <UiIcon name="document" size="navigation" />{{ t('public.documents.title') }}
      </UiHeading>
      <UiButton v-for="(item, key) in documents" :key="key" :icon="item.icon" variant="ghost" :to="{ name: key }">
        <span>{{ t(item.labelKey) }}</span>
      </UiButton>
    </nav>
  </div>
</template>
