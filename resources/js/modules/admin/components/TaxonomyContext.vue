<script setup lang="ts">
import { defineAsyncComponent, toRef } from 'vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { errorMessage } from '@/localization/apiErrors';
import { useTaxonomyContext } from '../api/taxonomy';

const OccupationMergeEditor = defineAsyncComponent(() => import('./OccupationMergeEditor.vue'));
const props = defineProps<{ entry: number; catalog?: string; disabled?: boolean }>();
const emit = defineEmits<{ locked: [locked: boolean]; merged: [canonicalId: number] }>();
const auth = useAuthStore();
const { text: t } = useLanguageStore();
const { data, error, isFetching, refetch } = useTaxonomyContext(toRef(props, 'entry'));
const jobs = ['categories', 'subcategories', 'professions', 'positions', 'skills', 'certifications'];
const candidates = ['categories', 'subcategories', 'professions', 'positions', 'skills', 'industries', 'certifications'];
const origin = (status: string) => t(status === 'unverified' ? 'common.status.unverified' : 'admin.taxonomy.origin.' + status);
</script>

<template>
    <div data-taxonomy-context class="min-w-0 space-y-3 border-t border-border pt-3">
        <p v-if="isFetching && !data" role="status">{{ t('common.ui.loading') }}</p>
        <div v-else-if="error" class="flex flex-wrap gap-2">
            <p role="alert">{{ errorMessage(error) }}</p>
            <UiButton icon="refresh" size="sm" variant="secondary" @click="refetch()">{{ t('components.states.refresh') }}</UiButton>
        </div>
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
                    <dt>{{ t('editor.referenceDescription') }}</dt>
                    <dd class="text-foreground">{{ origin(data.description_origin) }}</dd>
                </dl>
                <div v-for="source in data.sources" :key="source.uri" class="space-y-1 text-sm text-muted">
                    <p class="flex flex-wrap items-baseline gap-x-2">
                        <strong>{{ source.source }}</strong> {{ source.version }} {{ source.code }}
                        <code class="break-all">{{ source.uri }}</code>
                    </p>
                    <dl class="flex flex-wrap gap-x-4 gap-y-1">
                        <div v-if="source.label_source" class="flex gap-2">
                            <dt>{{ t('common.ui.name') }}</dt><dd class="text-foreground">{{ origin(source.label_source) }}</dd>
                        </div>
                        <div v-if="source.description_source" class="flex gap-2">
                            <dt>{{ t('editor.referenceDescription') }}</dt><dd class="text-foreground">{{ origin(source.description_source) }}</dd>
                        </div>
                    </dl>
                </div>
                <div v-for="classification in data.classifications" :key="classification.registry_id" class="flex flex-wrap gap-2 text-sm">
                    <b>{{ t('admin.references.kinds.isco_groups') }}</b>
                    <span>{{ classification.code }}</span> {{ classification.name }}
                </div>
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
