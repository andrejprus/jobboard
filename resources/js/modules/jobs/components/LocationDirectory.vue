<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { onBeforeRouteUpdate, useRouter } from 'vue-router';
import { formatNumber } from '@/localization/format';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import FormAutocomplete from '@/components/forms/FormAutocomplete.vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { useLanguageStore } from '@/stores/language';
import type { JobDiscoveryNode } from '@/types/openapi.generated';
import { discoveryLink } from '../utils/discoveryRoutes';
import JobDiscoveryLabel from './JobDiscoveryLabel.vue';

const props = defineProps<{ nodes: JobDiscoveryNode[]; localizedUrl?: string }>();
const language = useLanguageStore();
const { text: t } = language;
const history = useRouter().options.history;
const saved = history.state;
const query = ref(typeof saved.locationFilter === 'string' ? saved.locationFilter : '');
const openings = ref(saved.locationsWithJobs === true && props.nodes.some(node => node.jobs_count));

onBeforeRouteUpdate((to, from) => {
    if (to.params.kind === 'cities' && history.location === from.fullPath) {
        history.replace(from.fullPath, {
            locationFilter: query.value, locationsWithJobs: openings.value,
            locationScroll: window.scrollY, selectedLocation: String(to.params.entry),
        });
    }
});

onMounted(() => {
    if (typeof saved.locationScroll !== 'number') return;
    if (typeof saved.selectedLocation === 'string' && /^\d+$/u.test(saved.selectedLocation)) {
        document.querySelector<HTMLElement>('[data-location-id="' + saved.selectedLocation + '"]')?.focus({ preventScroll: true });
    }
    window.scrollTo({ top: saved.locationScroll, behavior: 'instant' });
});

function normalize(value: string) {
    return value.toLocaleLowerCase(language.current).normalize('NFD').replace(/\p{M}/gu, '')
        .replaceAll('ł', 'l').replaceAll('ø', 'o').replaceAll('ß', 'ss').trim().replace(/\s+/gu, ' ');
}

const indexed = computed(() => {
    const locale = language.current;
    const collator = new Intl.Collator(locale);
    return props.nodes.map(node => ({
        node, search: normalize(node.name),
        letter: node.name.trim().normalize('NFC').charAt(0).toLocaleUpperCase(locale),
        link: discoveryLink('countries', props.localizedUrl, node),
    })).sort((a, b) => collator.compare(a.letter, b.letter) || collator.compare(a.node.name, b.node.name));
});

const hasOpenings = computed(() => props.nodes.some(node => node.jobs_count));
const minSuggestionLength = 2;
const results = computed(() => {
    const value = normalize(query.value);
    const groups = new Map<string, typeof indexed.value>();
    const suggest = query.value.trim().length >= minSuggestionLength;
    const suggestions: string[] = [];
    let count = 0;
    for (const item of indexed.value) {
        if (openings.value && !item.node.jobs_count) continue;
        if (value && !item.search.includes(value)) continue;
        const group = groups.get(item.letter);
        if (group) group.push(item);
        else groups.set(item.letter, [item]);
        if (suggest) suggestions.push(item.node.name);
        count++;
    }
    return { groups, count, suggestions };
});

function jump(id: string) {
    const target = document.getElementById(id);
    target?.focus({ preventScroll: true });
    target?.scrollIntoView?.({ block: 'start' });
}

function focusFirstMatch() {
    document.querySelector<HTMLElement>('.location-index .discovery-branch')?.focus();
}

function reset() {
    query.value = '';
    openings.value = false;
    jump('location-query');
}
</script>

<template>
    <section class="location-browser" aria-labelledby="location-title">
        <div class="location-tools">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <UiHeading as="h2" id="location-title">{{ t('geography.cities') }}</UiHeading>
                <span class="location-matches text-sm text-secondary tabular-nums" role="status" aria-atomic="true">
                    {{ t('geography.matches', undefined, { count: results.count, total: formatNumber(nodes.length, undefined, language.current) }) }}
                </span>
            </div>
            <UiForm role="search" :aria-label="t('geography.cities')" @submit="focusFirstMatch">
                <FormSearchActions class="location-filters">
                    <FormField id="location-query" name="location" icon="location" :label="t('geography.findCity')">
                        <FormAutocomplete v-model="query" type="search" icon="location" :suggestions="results.suggestions"
                            prefiltered :min-chars="minSuggestionLength" @keydown.esc.prevent="reset" />
                    </FormField>
                    <template v-if="hasOpenings" #actions>
                        <FormCheckbox v-model="openings" icon="jobs" :label="t('geography.withJobs')" />
                    </template>
                </FormSearchActions>
            </UiForm>
            <nav v-if="results.count" id="location-letters" class="location-letters" :aria-label="t('geography.alphabet')">
                <UiLink v-for="letter in results.groups.keys()" :key="letter" purpose="reference"
                    :href="'#location-' + letter" @click.prevent="jump('location-' + letter)">{{ letter }}</UiLink>
            </nav>
            <div v-else class="ui-cluster gap-3">
                <p>{{ t('geography.noMatches') }}</p>
                <UiButton icon="clear" variant="secondary" @click="reset">{{ t('jobs.search.reset') }}</UiButton>
            </div>
        </div>
        <section v-for="[letter, items] in results.groups" :key="letter" class="location-group" :aria-labelledby="'location-' + letter">
            <div class="location-letter">
                <UiHeading as="h3" :id="'location-' + letter" tabindex="-1"><strong>{{ letter }}</strong><span>{{ items.length }}</span></UiHeading>
                <UiButton icon="lucide:chevron-up" variant="ghost" size="sm" @click="jump('location-query')">
                    {{ t('geography.alphabet') }}
                </UiButton>
            </div>
            <ul class="location-index grid sm:grid-cols-2 lg:grid-cols-3" role="list">
                <li v-for="{ node, link } in items" :key="node.id">
                    <UiLink purpose="record" class="discovery-branch discovery-branch-row" :to="link" :data-location-id="node.id">
                        <UiCountryFlag :code="node.country_code" />
                        <JobDiscoveryLabel :node="node" />
                    </UiLink>
                    <p v-if="node.description" class="text-sm text-secondary">{{ node.description }}</p>
                </li>
            </ul>
        </section>
    </section>
</template>
