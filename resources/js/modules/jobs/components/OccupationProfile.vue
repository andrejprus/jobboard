<script setup lang="ts">
import { computed, ref, shallowRef, watch } from 'vue';
import { useRoute } from 'vue-router';
import { loadOccupationRecommendations } from '@/api/references';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiAccordion from '@/components/ui/UiAccordion.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { useLanguageStore } from '@/stores/language';
import { errorMessage } from '@/localization/apiErrors';
import type { OccupationRecommendationsResponse, TaxonomyEntry } from '@/types/openapi.generated';
import { loadProfessionProfile } from '../api/discovery';
import { discoveryLink } from '../utils/discoveryRoutes';
import ProfessionLinks from './ProfessionLinks.vue';

const props = defineProps<{ profession: number; specialization?: number; expanded?: boolean }>();
const route = useRoute();
const language = useLanguageStore();
const { text: t } = language;
const selected = ref<string | undefined>(props.expanded ? 'profile' : undefined);
const profile = shallowRef<TaxonomyEntry>();
const recommendations = shallowRef<OccupationRecommendationsResponse['data']>();
const error = ref('');
const revision = ref(0);
const localeQuery = computed(() => route.query.lang ? language.current : undefined);
const aliases = computed(() => [...new Set(profile.value?.aliases?.map((row) => row.name))].filter((name) => name !== profile.value?.name));
const skills = computed(() => [
    { title: t('admin.references.occupationLinks.essential'), items: recommendations.value?.essential_skills },
    { title: t('admin.references.occupationLinks.optional'), items: recommendations.value?.optional_skills },
    { title: t('jobForm.ui.certificates'), items: recommendations.value?.certifications },
].filter((group) => group.items?.length));

watch([selected, () => props.profession, () => props.specialization, () => language.current, revision],
    async ([open, id, specialization, locale], _, onCleanup) => {
        profile.value = undefined;
        recommendations.value = undefined;
        error.value = '';
        if (!open) return;
        const request = new AbortController();
        const signal = request.signal;
        onCleanup(() => request.abort());
        try {
            const [entry, suggestions] = await Promise.all([
                loadProfessionProfile(id, { signal, params: { locale } }),
                loadOccupationRecommendations(id, { signal, params: { locale, specialization_id: specialization } }),
            ]);
            if (signal.aborted) return;
            profile.value = entry.data.data;
            recommendations.value = suggestions.data.data;
        } catch (reason) {
            if (!signal.aborted) error.value = errorMessage(reason);
        }
    }, { immediate: true });
</script>

<template>
    <UiAccordion v-model="selected" class="ui-surface min-w-0 rounded-lg" :items="[{ id: 'profile', label: t('jobs.discovery.professionProfile') }]">
        <template #profile>
            <StateBlock v-if="error" state="error" :message="error" :action-label="t('jobs.search.retry')" @action="revision++" />
            <div v-else-if="profile" class="space-y-4 wrap-anywhere">
                <UiHeading as="h4" size="md">{{ profile.name }}</UiHeading>
                <p v-if="profile.description && !expanded" class="max-w-prose">{{ profile.description }}</p>
                <p v-if="aliases.length" class="text-sm text-secondary">
                    <strong>{{ t('jobs.discovery.aliases') }}</strong> · {{ aliases.join(', ') }}
                </p>
                <ul v-if="profile.paths?.length" class="flex flex-wrap gap-2" role="list">
                    <li v-for="path in profile.paths" :key="path.subcategory_id ?? path.category_key" class="min-w-0">
                        <UiButton icon="category" variant="secondary" size="sm"
                            :to="discoveryLink('categories', localeQuery, path.subcategory_id
                                ? { id: path.subcategory_id, kind: 'subcategories' } : { id: path.category_id, kind: 'categories' })">
                            {{ [path.category_name, path.subcategory_name].filter(Boolean).join(' / ') }}
                        </UiButton>
                    </li>
                </ul>
                <ProfessionLinks list="specializations" :profession="profession" :specialization="specialization" />
                <div v-if="skills.length" class="grid gap-4 md:grid-cols-2">
                    <div v-for="group in skills" :key="group.title" class="space-y-2">
                        <UiHeading as="h4">{{ group.title }}</UiHeading>
                        <ul class="flex flex-wrap gap-2 text-sm" role="list">
                            <li v-for="entry in group.items" :key="entry.id" class="rounded-md bg-surface-muted px-2 py-1">{{ entry.name }}</li>
                        </ul>
                    </div>
                </div>
                <p v-if="recommendations?.qualification_review" class="text-sm text-secondary">{{ t('jobForm.taxonomy.qualificationReview') }}</p>
                <ProfessionLinks list="related" :profession="profession" :specialization="specialization" />
            </div>
            <StateBlock v-else-if="selected" state="loading" />
        </template>
    </UiAccordion>
</template>
