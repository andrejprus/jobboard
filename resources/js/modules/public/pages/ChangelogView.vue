<script setup lang="ts">
import UiForm from '@/components/forms/UiForm.vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import type { LocationQuery } from 'vue-router';
import StateBlock from '@/components/feedback/StateBlock.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import FormSearchInput from '@/components/forms/FormSearchInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import type { IconName, SemanticIconName } from '@/components/icons/registry';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import copy from '@/localization/fixed/changelog.lt.json';
import { formatApplicationName } from '@/localization/applicationName';
import { formatDate, formatNumber } from '@/localization/format';
import history from '../content/changelog.lt.json';

type Section = keyof typeof copy.sections;
type Change = { id: string; text: string; icon: string };
type Day = { date: string; sections: Partial<Record<Section, Change[]>> };
type Filters = { q: string; section: Section | ''; date: string };

const route = useRoute();
const router = useRouter();
const days: Day[] = history;
const availableSections = (Object.keys(copy.sections) as Section[])
    .filter((section) => days.some((day) => day.sections[section]?.length));
const dateValues = new Set(days.map(({ date }) => date));
const sectionIcons = {
    website: 'website', account: 'profile', jobSeekers: 'candidate', employers: 'companies',
    administrators: 'admin', translations: 'languages', maintenance: 'skills',
} as const satisfies Record<Section, SemanticIconName>;

const sectionValues = new Set<string>(availableSections);
const displayDate = (date: string) => formatDate(date, { dateStyle: 'long' }, 'lt');

const sectionOptions = [
    { value: '', label: copy.filters.allSections },
    ...availableSections.map((value) => ({ value, label: copy.sections[value] })),
];
const dateOptions = [
    { value: '', label: copy.filters.allDates },
    ...days.map(({ date }) => ({ value: date, label: displayDate(date) })),
];

function readFilters(query: LocationQuery): Filters {
    return {
        q: typeof query.q === 'string' ? query.q.trim() : '',
        section: typeof query.section === 'string' && sectionValues.has(query.section) ? query.section as Section : '',
        date: typeof query.date === 'string' && dateValues.has(query.date) ? query.date : '',
    };
}

const active = computed(() => readFilters(route.query));
const draft = ref<Filters>({ ...active.value });
let pending: ReturnType<typeof setTimeout> | undefined;
watch(active, (filters) => {
    if (draft.value.q.trim() === filters.q && draft.value.date === filters.date && draft.value.section === filters.section) return;
    clearTimeout(pending);
    draft.value = { ...filters };
});
watch(draft, () => {
    clearTimeout(pending);
    pending = setTimeout(applyFilters, 180);
}, { deep: true });
onBeforeUnmount(() => clearTimeout(pending));

const canClear = computed(() => [active.value, draft.value].some(({ q, section, date }) => q || section || date));
const normalize = (text: string) => text.toLocaleLowerCase('lt').normalize('NFD').replace(/\p{M}/gu, '');

const results = computed(() => {
    const { q, section, date } = draft.value;
    const terms = q ? normalize(q).split(/\s+/u).filter(Boolean) : [];
    const sections = section ? [section] : availableSections;

    return days.flatMap((day) => {
        if (date && day.date !== date) return [];
        const matches = sections.flatMap((key) => {
            const changes = day.sections[key] ?? [];
            const entries = terms.length ? changes.filter(({ text }) => {
                const searchable = normalize(`${copy.sections[key]} ${formatApplicationName(text)}`);
                return terms.every((term) => searchable.includes(term));
            }) : changes;
            return entries.length ? [{ key, entries }] : [];
        });
        return matches.length ? [{ date: day.date, sections: matches }] : [];
    });
});

const matchCount = computed(() => results.value.reduce((total, { sections }) =>
    total + sections.reduce((count, { entries }) => count + entries.length, 0), 0));
const pluralRules = new Intl.PluralRules('lt');
const countForms: Partial<Record<Intl.LDMLPluralRule, string>> = copy.results.count;
const resultMessage = computed(() => {
    const count = matchCount.value;
    if (!count) return copy.results.none;
    const pattern = countForms[pluralRules.select(count)] ?? copy.results.count.other;
    return pattern.replace('{count}', formatNumber(count, undefined, 'lt'));
});

function applyFilters() {
    clearTimeout(pending);
    const { q, section, date } = draft.value;
    return router.push({
        name: 'changelog',
        query: { q: q.trim() || undefined, section: section || undefined, date: date || undefined },
    });
}

function clearFilters() {
    draft.value = { q: '', section: '', date: '' };
    document.getElementById('changelog-query')?.focus();
    return applyFilters();
}
</script>

<template>
  <div lang="lt" dir="ltr" role="region" :aria-label="copy.title" data-changelog
    class="grid min-w-0 gap-8 py-8 sm:py-12">
    <header class="ui-section-flow">
      <UiHeading as="h1" size="xl" id="changelog-title" class="flex items-center gap-3">
        <UiIcon name="history" size="category" class="text-primary" />{{ copy.title }}
      </UiHeading>
      <p class="wrap-anywhere text-secondary">{{ formatApplicationName(copy.intro) }}</p>
    </header>

    <div class="grid gap-4">
      <UiForm :aria-label="copy.filters.label" class="ui-surface grid gap-4 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-4"
        @submit="applyFilters">
        <FormField icon="search" id="changelog-query" :label="copy.filters.query" class="min-w-0 sm:col-span-2">
          <template #label><UiIcon name="search" class="me-1" />{{ copy.filters.query }}</template>
          <FormSearchActions>
            <FormSearchInput v-model="draft.q" :clearable="false" />
            <template #actions>
              <UiButton type="submit" icon="filters" :aria-label="copy.filters.apply">
                <span class="hidden sm:inline">{{ copy.filters.apply }}</span>
              </UiButton>
              <UiButton v-if="canClear" variant="secondary" icon="refresh" :aria-label="copy.filters.clear" @click="clearFilters">
                <span class="hidden sm:inline">{{ copy.filters.clear }}</span>
              </UiButton>
            </template>
          </FormSearchActions>
        </FormField>
        <FormField icon="category" id="changelog-section" :label="copy.filters.section" class="min-w-0">
          <template #label><UiIcon name="category" class="me-1" />{{ copy.filters.section }}</template>
          <FormSelect v-model="draft.section" :clearable="false" :options="sectionOptions" />
        </FormField>
        <FormField icon="calendar" id="changelog-date" :label="copy.filters.date" class="min-w-0">
          <template #label><UiIcon name="calendar" class="me-1" />{{ copy.filters.date }}</template>
          <FormSelect v-model="draft.date" :clearable="false" :options="dateOptions" />
        </FormField>
      </UiForm>

      <p role="status" aria-atomic="true" :class="matchCount ? 'flex items-center gap-2 text-sm text-secondary' : 'sr-only'">
        <UiIcon name="document" />{{ resultMessage }}
      </p>
      <StateBlock v-if="!matchCount" :title="copy.results.none" :message="copy.results.hint" />
    </div>

    <ol v-if="matchCount" role="list" class="grid gap-8">
      <li v-for="day in results" :key="day.date" class="border-t border-subtle pt-6">
        <div role="region" :aria-label="displayDate(day.date)" class="grid gap-5 lg:grid-cols-4">
          <UiHeading as="h2" :id="`changelog-${day.date}`" class="flex items-baseline gap-2 text-balance">
            <UiIcon name="calendar" size="navigation" class="self-start mt-1 text-primary" />
            <time :datetime="day.date">{{ displayDate(day.date) }}</time>
          </UiHeading>
          <div class="grid min-w-0 gap-8 lg:col-span-3">
            <div v-for="section in day.sections" :key="section.key" class="grid gap-4">
              <UiHeading as="h3" class="flex items-center gap-2">
                <UiIcon :name="sectionIcons[section.key]" size="navigation" class="text-primary" />{{ copy.sections[section.key] }}
              </UiHeading>
              <ul role="list" class="grid gap-4 text-secondary">
                <li v-for="change in section.entries" :key="change.id" class="flex items-start gap-3">
                  <UiIcon :name="change.icon as IconName" class="mt-1" />
                  <span class="min-w-0">{{ formatApplicationName(change.text) }}</span>
                </li>
              </ul>
            </div>
          </div>
        </div>
      </li>
    </ol>
  </div>
</template>
