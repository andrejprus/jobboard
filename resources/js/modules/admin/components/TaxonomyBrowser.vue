<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';
import { computed, nextTick, ref, useTemplateRef } from 'vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import type { IconName } from '@/components/icons/registry';
import UiForm from '@/components/forms/UiForm.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import FormSearchInput from '@/components/forms/FormSearchInput.vue';
import { formatDate, formatNumber } from '@/localization/format';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import type { AdminTaxonomyPath } from '@/types/openapi.generated';
import TaxonomyExchange from './TaxonomyExchange.vue';
import TaxonomyBranch from './TaxonomyBranch.vue';
import { useReferenceSearch } from '../api/occupationLinks';
import { useTaxonomyQuality, type TaxonomyIssue } from '../api/taxonomy';

const props = defineProps<{ quality?: boolean; disabled?: boolean }>();
const emit = defineEmits<{ select: [row: AdminTaxonomyPath, trigger: EventTarget | null] }>();
const language = useLanguageStore();
const { text: t } = language;
const { search, applied, pending, apply } = useReferenceSearch();
const issue = ref<TaxonomyIssue>();
const problemList = useTemplateRef<HTMLElement>('problemList');
const health = props.quality ? useTaxonomyQuality() : null;
const data = computed(() => health?.data.value);
const numbers = (value: number) => formatNumber(value, {}, language.current);
const metrics = new Set(["categories","subcategories","professions","positions","skills","skill_groups","certifications","industries","isco_groups"]);
const label = (name: string) => t((metrics.has(name) ? 'admin.references.kinds.' : 'admin.taxonomy.') + name);
const metricIcons: Partial<Record<string, IconName>> = {
    categories: 'category', subcategories: 'lucide:list-tree', professions: 'jobs', positions: 'briefcase',
    skills: 'skills', skill_groups: 'skills', certifications: 'verification', industries: 'companies', isco_groups: 'category',
    specializations: 'lucide:git-branch', synonyms: 'lucide:tag', relationships: 'link', esco_occupations: 'jobs', isco_mappings: 'link',
    suggestions: 'messages', labels: 'languages', missing: 'languages', descriptions_translated: 'document', descriptions_missing: 'document',
};
async function selectIssue(key: TaxonomyIssue) {
    issue.value = key;
    search.value = '';
    apply();
    await nextTick();
    problemList.value?.focus();
}
</script>

<template>
    <UiCard variant="surface" class="min-w-0 space-y-4 p-4 sm:p-6">
        <template v-if="health">
            <UiRegion layout="toolbar">
                <UiHeading>{{ t('admin.taxonomy.summary') }}</UiHeading>
                <UiButton icon="refresh" variant="secondary" size="sm" :loading="health.isFetching.value" @click="health.refetch()">
                    {{ t('components.states.refresh') }}
                </UiButton>
            </UiRegion>
            <p v-if="health.error.value" role="alert">{{ errorMessage(health.error.value) }}</p>
            <UiLoadingState v-if="health.isFetching.value && !data" layout="dashboard" :label="t('common.ui.loading')" />
            <template v-if="data">
                <p v-if="data.dataset" class="flex flex-wrap items-center gap-2 text-sm text-muted">
                    <UiIcon name="history" /> {{ t('admin.translations.publicationVersion') }} {{ data.dataset.version }}
                    <span>{{ t('admin.taxonomy.imported') }}</span>
                    <time :datetime="data.dataset.imported_at">{{ formatDate(data.dataset.imported_at, { dateStyle: 'medium', timeStyle: 'short' }, language.current) }}</time>
                </p>
                <TaxonomyExchange :disabled="disabled" />
                <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2 xl:grid-cols-4">
                    <div v-for="(value, key) in { ...data.counts, labels: data.translations.labels, missing: data.translations.missing, descriptions_translated: data.translations.descriptions_translated, descriptions_missing: data.translations.descriptions_missing }"
                        :key="key" class="flex items-baseline justify-between gap-3 border-b border-border pb-2">
                        <dt class="flex items-center gap-1 text-sm text-muted">
                            <UiIcon :name="metricIcons[key] ?? 'statistics'" size="inline" />{{ label(key) }}
                        </dt>
                        <dd class="font-semibold tabular-nums">{{ numbers(value) }}</dd>
                    </div>
                </dl>
                <UiHeading>{{ t('admin.taxonomy.problems') }}</UiHeading>
                <div class="grid gap-3 lg:grid-cols-2">
                    <div v-for="(value, key) in data.problems" :key="key" class="min-w-0">
                        <UiButton v-if="value" class="w-full justify-between" icon="warning" :data-taxonomy-issue="key"
                            :variant="issue === key ? 'primary' : 'secondary'" :aria-pressed="issue === key" @click="selectIssue(key)">
                            {{ label(key) }} <strong>{{ numbers(value) }}</strong>
                        </UiButton>
                        <div v-else class="flex items-center gap-2 py-2 text-sm text-muted">
                            <UiIcon name="success" color="success" /> {{ label(key) }} <span class="ms-auto">{{ numbers(value) }}</span>
                        </div>
                    </div>
                </div>
            </template>
        </template>
        <div v-if="!quality || issue" ref="problemList" :tabindex="issue ? -1 : undefined" class="space-y-3">
            <UiHeading v-if="issue">{{ label(issue) }}</UiHeading>
            <UiForm validation-route="audience.admin.taxonomy.tree" :validation-values="{ q: search, issue }" @submit="apply">
                <FormField name="q" id="admin-taxonomy-query" icon="search" :label="t('common.fields.search')"
                    :description="t('admin.references.searchByCodeOrTranslation')" :disabled="disabled">
                    <FormSearchActions>
                      <FormSearchInput v-model="search" :pending="pending" maxlength="100" />
                      <template #actions>
                        <UiButton icon="search" type="submit" :disabled="disabled" :loading="pending">{{ t('common.fields.search') }}</UiButton>
                      </template>
                    </FormSearchActions>
                </FormField>
            </UiForm>
            <TaxonomyBranch :issue="issue" :query="applied" :disabled="disabled || pending" @select="(row, trigger) => emit('select', row, trigger)" />
        </div>
    </UiCard>
</template>
