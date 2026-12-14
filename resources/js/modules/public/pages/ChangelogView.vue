<script setup lang="ts">
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiTabs from '@/components/navigation/UiTabs.vue';
import ChangelogHeader from '../components/ChangelogHeader.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import ChangelogFilters from '../components/ChangelogFilters.vue';
import ChangelogTimeline from '../components/ChangelogTimeline.vue';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import type { LocationQuery } from 'vue-router';
import copy from '@/localization/fixed/changelog.lt.json';
import { formatApplicationName } from '@/localization/applicationName';
import { formatDate, formatNumber } from '@/localization/format';
import website from '../content/changelog.lt.json';
import mobile from '../content/changelog.mobile.lt.json';

import ChangelogCategories from '../components/ChangelogCategories.vue';
import type { Day, Section } from '../content/changelog';

type Filters = { q: string; section: Section | ''; date: string };

const route = useRoute();
const router = useRouter();
const tabs = [
    { id: 'website', icon: 'website', label: copy.tabs.website },
    { id: 'mobile', icon: 'smartphone', label: copy.tabs.mobile },
];
const tab = computed(() => route.query.tab === 'mobile' ? 'mobile' : 'website');
const days = computed<Day[]>(() => tab.value === 'mobile' ? mobile : website);
const availableSections = computed(() => (Object.keys(copy.sections) as Section[])
    .filter((section) => days.value.some((day) => day.sections[section]?.length)));
const displayDate = (date: string) => formatDate(date, { dateStyle: 'long' }, 'lt');

const sectionOptions = computed(() => [
    { value: '', label: copy.filters.allSections },
    ...availableSections.value.map((value) => ({ value, label: copy.sections[value] })),
]);
const dateOptions = computed(() => [
    { value: '', label: copy.filters.allDates },
    ...days.value.map(({ date }) => ({ value: date, label: displayDate(date) })),
]);

function changeTab(next: string) {
    clearTimeout(pending);
    return router.push({ name: 'changelog', query: { tab: next === 'mobile' ? 'mobile' : undefined, lang: route.query.lang } });
}

function readFilters(query: LocationQuery): Filters {
    return {
        q: typeof query.q === 'string' ? query.q.trim() : '',
        section: typeof query.section === 'string' && availableSections.value.includes(query.section as Section) ? query.section as Section : '',
        date: typeof query.date === 'string' && days.value.some(({ date }) => date === query.date) ? query.date : '',
    };
}

const active = computed(() => readFilters(route.query));
const draft = ref<Filters>({ ...active.value });
let pending: ReturnType<typeof setTimeout> | undefined;
watch(active, (filters) => {
    clearTimeout(pending);
    if (draft.value.q.trim() === filters.q && draft.value.date === filters.date && draft.value.section === filters.section) return;
    draft.value = { ...filters };
});
watch(draft, () => {
    clearTimeout(pending);
    const { q, section, date } = draft.value;
    if (q.trim() === active.value.q && section === active.value.section && date === active.value.date) return;
    pending = setTimeout(applyFilters, 180);
}, { deep: true });
onBeforeUnmount(() => clearTimeout(pending));

const canClear = computed(() => [active.value, draft.value].some(({ q, section, date }) => q || section || date));
const normalize = (text: string) => text.toLocaleLowerCase('lt').normalize('NFD').replace(/\p{M}/gu, '');

const matchingDays = computed(() => {
    const { q } = draft.value;
    const terms = q ? normalize(q).split(/\s+/u).filter(Boolean) : [];
    const sections = availableSections.value;

    return days.value.flatMap((day) => {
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

const calendarDates = computed(() => matchingDays.value
    .filter(day => !draft.value.section || day.sections.some(item => item.key === draft.value.section))
    .map(day => day.date));
const matches = computed(() => matchingDays.value.filter(day => !draft.value.date || day.date === draft.value.date));
const categories = computed(() => {
    const totals = new Map<Section, number>();
    for (const day of matches.value) {
        for (const { key, entries } of day.sections) {
            totals.set(key, (totals.get(key) ?? 0) + entries.length);
        }
    }
    return availableSections.value.map((key) => ({ key, count: totals.get(key) ?? 0 }));
});
const results = computed(() => {
    if (!draft.value.section) return matches.value;
    return matches.value.flatMap((day) => {
        const sections = day.sections.filter(({ key }) => key === draft.value.section);
        return sections.length ? [{ date: day.date, sections }] : [];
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
        query: { tab: tab.value === 'mobile' ? 'mobile' : undefined, lang: route.query.lang, q: q.trim() || undefined, section: section || undefined, date: date || undefined },
    });
}

async function selectCategory(section: Filters['section']) {
    draft.value.section = section;
    await applyFilters();
    await nextTick();
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce), (forced-colors: active)').matches;
    window.scrollTo({ top: 0, behavior: reduce ? 'instant' : 'smooth' });
}

function clearFilters() {
    draft.value = { q: '', section: '', date: '' };
    document.getElementById('changelog-query')?.focus();
    return applyFilters();
}
</script>

<template>
  <UiRegion lang="lt" dir="ltr" role="region" :aria-label="copy.title" data-changelog
    class="changelog-page">
    <ChangelogHeader :date="results[0]?.date ?? days[0]?.date" />
    <UiTabs class="changelog-tabs" :items="tabs" :model-value="tab" :label="copy.title" @update:model-value="changeTab">
      <template #[tab]>
        <UiRegion class="changelog-panel">
          <ChangelogFilters v-model:query="draft.q" v-model:section="draft.section" v-model:date="draft.date"
            :section-options="sectionOptions" :date-options="dateOptions" :calendar-dates="calendarDates" :can-clear="canClear" :match-count="matchCount"
            :result-message="resultMessage" @apply="applyFilters" @clear="clearFilters" />
          <UiRegion class="changelog-results">
            <ChangelogCategories v-if="categories.length > 1" :model-value="draft.section" :items="categories" @update:model-value="selectCategory" />
            <UiRegion :key="draft.section + ':' + draft.date" class="ui-fade-in">
              <ChangelogTimeline v-if="matchCount" :results="results" :display-date="displayDate" />
              <StateBlock v-else :title="copy.results.none" :message="copy.results.hint" />
            </UiRegion>
          </UiRegion>
        </UiRegion>
      </template>
    </UiTabs>
  </UiRegion>
</template>
