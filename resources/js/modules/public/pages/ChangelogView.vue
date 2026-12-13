<script setup lang="ts">
import UiText from '@/components/ui/UiText.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import ChangelogFilters from '../components/ChangelogFilters.vue';
import ChangelogTimeline from '../components/ChangelogTimeline.vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import type { LocationQuery } from 'vue-router';
import UiIcon from '@/components/icons/UiIcon.vue';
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
  <UiRegion lang="lt" dir="ltr" role="region" :aria-label="copy.title" data-changelog
    class="grid min-w-0 gap-8 py-8 sm:py-12">
    <UiRegion as="header" class="ui-section-flow">
      <UiHeading as="h1" size="xl" id="changelog-title" class="changelog-line gap-3">
        <UiIcon name="history" size="category" class="text-primary" /><UiText as="span" inherit>{{ copy.title }}</UiText>
      </UiHeading>
      <UiText inherit class="wrap-anywhere text-secondary">{{ formatApplicationName(copy.intro) }}</UiText>
    </UiRegion>

    <ChangelogFilters v-model:query="draft.q" v-model:section="draft.section" v-model:date="draft.date"
      :section-options="sectionOptions" :date-options="dateOptions" :can-clear="canClear" :match-count="matchCount"
      :result-message="resultMessage" @apply="applyFilters" @clear="clearFilters" />
    <ChangelogTimeline v-if="matchCount" :results="results" :display-date="displayDate" />
  </UiRegion>
</template>
