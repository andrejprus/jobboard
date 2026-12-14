<script setup lang="ts">
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import type { IconName } from '@/components/icons/registry';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiFaqGroup from '@/components/ui/UiFaqGroup.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import FormAutocomplete from '@/components/forms/FormAutocomplete.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import { useLanguageStore } from '@/stores/language';
import type { loadPublicContent } from '../api';
import { readFaq, starterQuestions } from '../content/faq';

const props = defineProps<{ entry: Awaited<ReturnType<typeof loadPublicContent>>['data']['data'] | null }>();
const expanded = defineModel<string[]>('expanded', { required: true });
const language = useLanguageStore();
const { text: t } = language;
const query = ref('');
const category = ref('');
type AccordionQuestion = { id: string; label: string; content: string; category: string };
const questions = computed<AccordionQuestion[]>(() => {
    const rows = props.entry ? readFaq(props.entry.body_document) : starterQuestions(t);
    return rows?.filter(({ question, answer }) => question.trim() && answer.trim())
        .map(({ question, answer, category }, index) => ({
            id: String(index), label: question, content: answer, category: category?.trim() || '',
        })) ?? [];
});
const categories = computed(() => [...new Set(questions.value.map((row) => row.category).filter(Boolean))]);
watch([() => language.current, categories], ([locale, names], [previous]) => {
    if (locale !== previous || !names.includes(category.value)) category.value = '';
});
const normalize = (value: string) => value.toLocaleLowerCase(language.current).normalize('NFD').replace(/\p{M}/gu, '');
const icons: Record<string, IconName> = {
    account: 'login', search: 'search', locations: 'location', profile: 'profile',
    applications: 'lucide:clipboard-list', company: 'lucide:building-2', hiring: 'jobs', support: 'lucide:shield-check',
};
const categoryIcons = computed(() => new Map(Object.entries(icons).map(([name, icon]) => [t('faq.categories.' + name), icon])));
const filtered = computed(() => {
    const words = normalize(query.value).trim().split(/\s+/u).filter(Boolean);
    if (!words.length) return questions.value;
    return questions.value.filter((row) => {
        const searchable = normalize([row.category, row.label, row.content].join(' '));
        return words.every((word) => searchable.includes(word));
    });
});
const groups = computed(() => {
    const byName = new Map<string, AccordionQuestion[]>();
    for (const row of filtered.value) {
        const items = byName.get(row.category) ?? [];
        items.push(row);
        byName.set(row.category, items);
    }
    return byName;
});
const choices = computed(() => ['', ...categories.value].map((name) => ({
    name, title: name || t('public.faq.allCategories'), icon: categoryIcons.value.get(name) ?? 'category' as const,
    count: name ? groups.value.get(name)?.length ?? 0 : filtered.value.length,
})));
const visibleGroups = computed(() => [...groups.value]
    .filter(([name]) => !category.value || category.value === name)
    .map(([name, items]) => ({ name, items, icon: categoryIcons.value.get(name) ?? 'help' as const })));
const suggestions = computed(() => visibleGroups.value.flatMap(({ name, items, icon }) =>
    items.map(({ label, content }) => ({
        value: label, group: name, icon, keywords: [name, content],
    }))));
function revealAnswer(choice: { value: string; group?: string }) {
    const row = visibleGroups.value.find(group => group.name === (choice.group ?? ''))
        ?.items.find(item => item.label === choice.value);
    if (row && !expanded.value.includes(row.id)) expanded.value = [...expanded.value, row.id];
}
const results = useTemplateRef<HTMLElement>('results');
async function selectCategory(name: string) {
    category.value = name;
    await nextTick();
    if (results.value && results.value.getBoundingClientRect().top < 0) results.value.scrollIntoView({ block: 'start' });
}
function clearFilters() {
    query.value = '';
    category.value = '';
    document.getElementById('faq-query')?.focus();
}
</script>

<template>
  <UiCard as="div" variant="surface" class="faq-intro">
    <slot />
    <div v-if="questions.length" class="faq-filters">
      <FormField icon="search" id="faq-query" :label="t('public.faq.search')">
        <FormAutocomplete v-model="query" type="search" icon="search" :suggestions="suggestions"
          :min-chars="1" :lang="entry?.locale" @select="revealAnswer" />
      </FormField>
      <FormField v-if="categories.length" class="lg:hidden" icon="category" id="faq-category" :label="t('public.faq.category')">
        <FormSelect searchable v-model="category" :placeholder="t('public.faq.allCategories')" :options="categories" />
      </FormField>
    </div>
    <div class="faq-art" aria-hidden="true">
      <span class="faq-art-question"><UiIcon name="help" size="information" :stroke="1.75" /></span>
      <span class="faq-art-answer"><UiIcon name="lucide:ellipsis" size="information" /></span>
      <UiIcon name="lucide:sparkles" size="primary" />
    </div>
  </UiCard>
  <div class="faq-layout" :class="{ 'faq-layout-topics': categories.length }">
    <UiCard v-if="categories.length" as="nav" variant="surface" class="faq-topics hidden lg:grid" :aria-label="t('public.faq.category')">
      <UiHeading as="h2" size="sm" class="faq-topics-title">{{ t('public.faq.category') }}</UiHeading>
      <UiButton v-for="choice in choices" :key="choice.name" :icon="choice.icon" variant="ghost"
        :aria-pressed="choice.name === category" @click="selectCategory(choice.name)">
        <span class="min-w-0 flex-1 text-start wrap-anywhere">{{ choice.title }}</span>
        <span class="faq-count">{{ choice.count }}</span>
      </UiButton>
    </UiCard>
    <div ref="results" class="faq-copy" :aria-label="t('public.faq.questions')" role="region">
      <UiFaqGroup v-for="group in visibleGroups" :key="group.name" v-model="expanded"
        :lang="entry?.locale" :items="group.items" :icon="group.icon" :title="group.name || t('public.faq.questions')" />
      <UiCard v-if="!visibleGroups.length && questions.length" variant="surface" class="faq-empty">
        <p role="status" class="text-secondary">{{ t('public.faq.empty') }}</p>
        <UiButton icon="refresh" variant="secondary" size="sm" @click="clearFilters">{{ t('components.selection.clearAll') }}</UiButton>
      </UiCard>
      <RichTextContent v-if="!questions.length && entry" :value="entry.body_document ?? entry.body" :lang="entry.locale" class="wrap-anywhere" />
      <aside class="faq-contact" aria-labelledby="faq-contact">
        <div class="min-w-0 space-y-1 wrap-anywhere">
          <UiHeading id="faq-contact" as="h2" size="sm">{{ t('public.faq.contactTitle') }}</UiHeading>
          <p class="text-sm text-secondary">{{ t('public.faq.contactText') }}</p>
        </div>
        <UiButton icon="email" :to="{ name: 'contact' }" variant="secondary">{{ t('navigation.public.contact') }}</UiButton>
      </aside>
    </div>
  </div>
</template>
