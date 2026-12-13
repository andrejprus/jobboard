<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';
import { computed, defineAsyncComponent, toRef } from 'vue';
import UiAccordion from '@/components/ui/UiAccordion.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { errorMessage } from '@/localization/apiErrors';
import { displayName } from '@/modules/jobs/utils/jobPresentation';
import { useTaxonomyContext } from '../api/taxonomy';

const OccupationMergeEditor = defineAsyncComponent(() => import('./OccupationMergeEditor.vue'));
const props = defineProps<{ entry: number; catalog?: string; disabled?: boolean }>();
const emit = defineEmits<{ locked: [locked: boolean]; merged: [canonicalId: number] }>();
const auth = useAuthStore();
const language = useLanguageStore();
const { text: t } = language;
const { data, error, isFetching, refetch } = useTaxonomyContext(toRef(props, 'entry'));
const translationOrigins = computed(() => data.value?.translation_origins ?? []);
const jobs = ['categories', 'subcategories', 'professions', 'positions', 'skills', 'certifications'];
const candidates = ['categories', 'subcategories', 'professions', 'positions', 'skills', 'industries', 'certifications'];
const origin = (status: string) => t(status === 'unverified' ? 'common.status.unverified' : 'admin.taxonomy.origin.' + status);
</script>

<template>
    <div data-taxonomy-context class="min-w-0 space-y-3 border-t border-border pt-3">
        <UiLoadingState v-if="isFetching && !data" :label="t('common.ui.loading')" />
        <UiRegion v-else-if="error" layout="actions">
            <p role="alert">{{ errorMessage(error) }}</p>
            <UiButton icon="refresh" size="sm" variant="secondary" @click="refetch()">{{ t('components.states.refresh') }}</UiButton>
        </UiRegion>
        <template v-else-if="data">
            <div class="flex flex-wrap items-center gap-2">
                <UiIcon name="category" />
                <strong class="break-words">{{ data.name }}</strong>
                <span class="text-sm text-muted">{{ t('admin.references.kinds.' + data.kind) }}</span>
                <UiButton v-if="catalog" icon="close" :to="{ name: 'admin.' + catalog }" size="sm" variant="ghost">
                    {{ t('admin.translations.clearFilters') }}
                </UiButton>
            </div>
            <template v-if="!catalog">
                <dl v-if="data.description_origin && !data.sources.length" class="flex flex-wrap gap-2 text-sm text-muted">
                    <dt class="flex items-center gap-1"><UiIcon name="document" size="inline" />{{ t('editor.referenceDescription') }}</dt>
                    <dd class="text-foreground">{{ origin(data.description_origin) }}</dd>
                </dl>
                <div v-for="source in data.sources" :key="source.uri" class="space-y-1 text-sm text-muted">
                    <p class="flex flex-wrap items-baseline gap-x-2">
                        <strong>{{ source.source }}</strong> {{ source.version }} {{ source.code }}
                        <code class="break-all">{{ source.uri }}</code>
                    </p>
                    <dl class="flex flex-wrap gap-x-4 gap-y-1">
                        <div v-if="source.label_source" class="flex gap-2">
                            <dt class="flex items-center gap-1"><UiIcon name="lucide:tag" size="inline" />{{ t('common.ui.name') }}</dt><dd class="text-foreground">{{ origin(source.label_source) }}</dd>
                        </div>
                        <div v-if="source.description_source" class="flex gap-2">
                            <dt class="flex items-center gap-1"><UiIcon name="document" size="inline" />{{ t('editor.referenceDescription') }}</dt><dd class="text-foreground">{{ origin(source.description_source) }}</dd>
                        </div>
                    </dl>
                </div>
                <div v-for="classification in data.classifications" :key="classification.registry_id" class="flex flex-wrap gap-2 text-sm">
                    <b>{{ t('admin.references.kinds.isco_groups') }}</b>
                    <span>{{ classification.code }}</span> {{ classification.name }}
                </div>
                <UiAccordion v-if="translationOrigins.length" :items="[{ id: 'translation-origins', label: t('admin.translations.languageCoverage') }]" :disabled="disabled">
                    <template #translation-origins>
                        <ul class="divide-y divide-border">
                            <li v-for="translation in translationOrigins" :key="translation.locale" class="flex flex-wrap items-baseline gap-x-4 gap-y-1 py-2 text-sm">
                                <UiFlagLabel class="min-w-32 font-semibold" :locale="translation.locale"
                                    :label="displayName(language.current, 'language', translation.locale)" />
                                <dl class="flex flex-wrap gap-x-4 gap-y-1">
                                    <UiRegion layout="actions">
                                        <dt class="flex items-center gap-1 text-muted"><UiIcon name="lucide:tag" size="inline" />{{ t('common.ui.name') }}</dt>
                                        <dd>{{ translation.label_source ? origin(translation.label_source) : t('admin.translations.noValue') }}</dd>
                                    </UiRegion>
                                    <UiRegion layout="actions">
                                        <dt class="flex items-center gap-1 text-muted"><UiIcon name="document" size="inline" />{{ t('editor.referenceDescription') }}</dt>
                                        <dd>{{ translation.description_source ? origin(translation.description_source) : t('admin.translations.noValue') }}</dd>
                                    </UiRegion>
                                </dl>
                            </li>
                        </ul>
                    </template>
                </UiAccordion>
            </template>
            <nav class="flex flex-wrap items-center gap-2" :aria-label="t('admin.taxonomy.context')">
                <UiButton v-if="catalog !== 'jobs' && jobs.includes(data.kind) && auth.can('admin.jobs')" icon="jobs" size="sm" variant="secondary"
                    :to="{ name: 'admin.jobs', query: { reference_id: entry } }">{{ t('navigation.admin.jobs') }}</UiButton>
                <UiButton v-if="catalog !== 'candidates' && candidates.includes(data.kind) && auth.can('admin.candidates')" icon="candidates" size="sm" variant="secondary"
                    :to="{ name: 'admin.candidates', query: { reference_id: entry } }">{{ t('navigation.admin.candidates') }}</UiButton>
                <UiButton v-if="catalog !== 'audit-log' && auth.can('admin.audit')" icon="history" size="sm" variant="secondary"
                    :to="{ name: 'admin.audit-log', query: { reference_id: entry } }">{{ t('navigation.admin.audit-log') }}</UiButton>
            </nav>
            <OccupationMergeEditor v-if="!catalog && data.merge_eligible" :key="entry" :entry="entry" :code="data.code" :disabled="disabled"
                @locked="emit('locked', $event)" @merged="emit('merged', $event)" />
        </template>
    </div>
</template>
