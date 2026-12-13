<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import type { IconName } from '@/components/icons/registry';
import UiPagination from '@/components/navigation/UiPagination.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { formatNumber } from '@/localization/format';
import { errorMessage } from '@/localization/apiErrors';
import { displayName } from '@/modules/jobs/utils/jobPresentation';
import { useLanguageStore } from '@/stores/language';
import type { AdminTaxonomyPath } from '@/types/openapi.generated';
import { useTaxonomyBranch, type TaxonomyIssue } from '../api/taxonomy';
import TaxonomyPathNode, { type TaxonomySearchNode } from './TaxonomyPathNode.vue';

const props = defineProps<{ parentId?: number; query?: string; issue?: TaxonomyIssue; trail?: number[]; disabled?: boolean }>();
const emit = defineEmits<{ select: [row: AdminTaxonomyPath, trigger: EventTarget | null] }>();
const language = useLanguageStore();
const { text: t } = language;
const page = ref(1);
const expanded = ref<number>();
watch(() => [props.query, props.issue, props.parentId], () => { page.value = 1; expanded.value = undefined; }, { flush: 'sync' });
watch(page, () => { expanded.value = undefined; });
const { data, isFetching, error, refetch } = useTaxonomyBranch(props, page);
const paths = computed<TaxonomySearchNode[]>(() => {
    const root: TaxonomySearchNode[] = [];
    for (const match of data.value?.data ?? []) {
        let branch = root;
        const ancestors = props.query || props.issue ? match.ancestors : [];
        for (const ancestor of [...ancestors, match]) {
            let node = branch.find(({ path }) => path.registry_id === ancestor.registry_id);
            if (!node) {
                node = { path: ancestor, children: [] };
                branch.push(node);
            }
            if (ancestor === match) node.match = match;
            branch = node.children;
        }
    }
    return root;
});
const kindLabel = (kind: string) => t('admin.references.kinds.' + kind);
const percent = (value: number) => formatNumber(value / 100, { style: 'percent' }, language.current);
const toggle = (id: number) => { expanded.value = expanded.value === id ? undefined : id; };
</script>

<template>
    <div class="min-w-0 space-y-3" :aria-busy="isFetching">
        <p v-if="error" role="alert">
            {{ errorMessage(error) }}
            <UiButton icon="refresh" size="sm" variant="secondary" @click="refetch()">{{ t('common.retry') }}</UiButton>
        </p>
        <p v-else-if="isFetching" role="status" class="inline-flex items-center gap-2 text-sm text-muted">
            <UiIcon name="loading" loading />{{ t('common.ui.loading') }}
        </p>
        <p v-else-if="!data?.data.length" role="status" class="text-sm text-muted">{{ t('components.noData') }}</p>
        <ul v-else class="divide-y divide-border" :aria-label="t('admin.taxonomy.tree')">
            <TaxonomyPathNode v-for="item in paths" :key="item.path.registry_id" :node="item" :disabled="disabled"
                @select="(row, trigger) => emit('select', row, trigger)">
              <template #match="{ node, hasPathChildren }">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="min-w-0 flex-1 basis-64">
                        <div class="flex items-center gap-2">
                            <UiIcon :name="(node.icon ?? 'category') as IconName" color="primary" size="navigation" />
                            <UiButton v-if="node.children_count && !hasPathChildren && !trail?.includes(node.registry_id)" unstyled
                                class="flex min-h-10 min-w-0 items-center gap-2 rounded-md text-start font-semibold hover:text-primary"
                                :aria-expanded="expanded === node.registry_id" :disabled="disabled" @click="toggle(node.registry_id)">
                                <span class="wrap-anywhere" dir="auto">{{ node.name }}</span>
                                <UiIcon name="chevron-right" :class="{ 'rotate-90': expanded === node.registry_id }" />
                            </UiButton>
                            <strong v-else class="wrap-anywhere" dir="auto">{{ node.name }}</strong>
                        </div>
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted">
                            <span>{{ kindLabel(node.kind) }}</span>
                            <span class="inline-flex items-center gap-1">
                                <UiIcon :name="node.active ? 'success' : 'close'" :color="node.active ? 'success' : 'currentColor'" />
                                {{ t(node.active ? 'admin.references.active' : 'admin.references.inactive') }}
                            </span>
                        </div>
                    </div>
                    <dl class="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                        <div v-if="node.kind === 'categories'">
                            <dt class="flex items-center gap-1 text-muted"><UiIcon name="lucide:list-tree" size="inline" />{{ kindLabel('subcategories') }}</dt><dd class="font-semibold">{{ node.branches_count }}</dd>
                        </div>
                        <div v-if="node.kind === 'subcategories' || node.professions_count">
                            <dt class="flex items-center gap-1 text-muted"><UiIcon name="jobs" size="inline" />{{ kindLabel('professions') }}</dt><dd class="font-semibold">{{ node.professions_count }}</dd>
                        </div>
                        <div v-if="node.kind === 'professions'">
                            <dt class="flex items-center gap-1 text-muted"><UiIcon name="lucide:git-branch" size="inline" />{{ t('admin.taxonomy.specializations') }}</dt><dd class="font-semibold">{{ node.specializations_count }}</dd>
                        </div>
                        <div v-if="['categories', 'subcategories', 'professions', 'positions'].includes(node.kind)">
                            <dt class="flex items-center gap-1 text-muted"><UiIcon name="briefcase" size="inline" />{{ t('admin.dashboard.activeJobs') }}</dt><dd class="font-semibold">{{ node.jobs_count }}</dd>
                        </div>
                        <div>
                            <dt class="flex items-center gap-1 text-muted"><UiIcon name="languages" size="inline" />{{ t('admin.references.localizedNames') }}</dt>
                            <dd class="font-semibold">
                                {{ percent(node.coverage) }}
                                <span v-if="node.missing_locales.length" class="font-normal text-danger">
                                    {{ t('admin.translations.missingLanguages', undefined, { languages: node.missing_locales.map(code => displayName(language.current, 'language', code)).join(', ') }) }}
                                </span>
                            </dd>
                        </div>
                        <div>
                            <dt class="flex items-center gap-1 text-muted"><UiIcon name="document" size="inline" />{{ t('admin.taxonomy.descriptions') }}</dt>
                            <dd class="font-semibold">
                                {{ percent(node.description_coverage) }}
                                <span v-if="node.missing_description_locales.length" class="font-normal text-danger">
                                    {{ t('admin.translations.missingLanguages', undefined, { languages: node.missing_description_locales.map(code => displayName(language.current, 'language', code)).join(', ') }) }}
                                </span>
                            </dd>
                        </div>
                    </dl>
                    <UiButton icon="edit" variant="secondary" size="sm" :disabled="disabled" :title="node.name" @click="emit('select', node, $event.currentTarget)">
                        {{ t('common.ui.edit') }}
                    </UiButton>
                </div>
                <TaxonomyBranch v-if="expanded === node.registry_id" :parent-id="node.registry_id"
                    :trail="[...(trail ?? []), node.registry_id]" :disabled="disabled" class="mt-2 border-s border-border ps-2 sm:ps-4"
                    @select="(row, trigger) => emit('select', row, trigger)" />
              </template>
            </TaxonomyPathNode>
        </ul>
        <UiPagination v-if="data && data.meta.last_page > 1" v-model:page="page" :disabled="disabled || isFetching"
            :label="t('admin.taxonomy.tree')" :last-page="data.meta.last_page" />
    </div>
</template>
