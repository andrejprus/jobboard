<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import { computed, ref, watch } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { formatNumber } from '@/localization/format';
import { errorMessage } from '@/localization/apiErrors';
import type { TranslationStatus } from '@/generated/enums';
import { useLanguageStore } from '@/stores/language';
import UiAccordion from '@/components/ui/UiAccordion.vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { workspaceApi } from './api';
import { statusTone } from './presentation';

const props = defineProps<{ locale: string; scope: readonly unknown[]; loadingKey: string }>();
const emit = defineEmits<{ edit: [key: string] }>();
const language = useLanguageStore();
const { text: t } = language;
const module = ref('');
const group = ref('');

const moduleLabels: Readonly<Record<string, string>> = {
    Media: 'company.manager.field.media_gallery',
    JobCategories: 'jobs.discovery.categories',
    Seo: 'navigation.admin.seo',
    Users: 'navigation.admin.users',
    Identity: 'navigation.employer.account',
    Jobs: 'navigation.admin.jobs',
    Applications: 'navigation.admin.applications',
    Notifications: 'navigation.employer.notifications',
    Candidates: 'navigation.admin.candidates',
    Companies: 'navigation.admin.companies',
    CompanyTeams: 'navigation.employer.team',
    ContentManagement: 'navigation.admin.content',
    Analytics: 'navigation.admin.analytics',
    Reports: 'navigation.employer.reports',
    Interviews: 'navigation.employer.interviews',
    CandidateProfiles: 'navigation.candidate.mobile.profile',
    Geography: 'navigation.admin.geography',
    Localization: 'navigation.admin.languages',
    Moderation: 'navigation.admin.moderation',
    JobOffers: 'navigation.employer.offers',
    Settings: 'navigation.admin.settings',
    Resumes: 'navigation.candidate.resumes',
    Recruitment: 'admin.dashboard.recruitment',
    Security: 'admin.ui.security-center',
    System: 'admin.ui.system-health',
    Tasks: 'navigation.employer.tasks',
    TranslationManagement: 'navigation.admin.translations',
};

const summaries = useQuery({
    queryKey: computed(() => [...props.scope, 'enum-groups', props.locale] as const),
    queryFn: ({ signal }) => workspaceApi.enumGroups(props.locale, signal),
    retry: false,
});
const details = useQuery({
    queryKey: computed(() => [...props.scope, 'enum-cases', props.locale, group.value] as const),
    queryFn: ({ signal }) => workspaceApi.enumCases(props.locale, group.value, signal),
    enabled: computed(() => group.value !== ''),
    retry: false,
});
const modules = computed(() => {
    const grouped = new Map<string, { id: string; label: string }[]>();
    for (const { class: className, group, module } of summaries.data.value?.data ?? []) {
        const groups = grouped.get(module) ?? [];
        groups.push({ id: group, label: className.split('\\').at(-1) ?? group });
        grouped.set(module, groups);
    }
    return [...grouped].map(([id, groups]) => ({ id, label: moduleLabels[id] ? t(moduleLabels[id]) : id, groups }));
});
const count = (value: number) => formatNumber(value, undefined, language.current);
const statusLabel = (value: TranslationStatus) => t(`enums.translation_status.${value}.label`, value);
const coverage = (translated: number, total: number) => t('admin.translations.coverageCount', undefined, {
    translated: count(translated), total: count(total),
});

function selectModule(value: unknown) {
    module.value = typeof value === 'string' ? value : '';
    group.value = '';
}
function selectGroup(value: unknown) {
    group.value = typeof value === 'string' ? value : '';
}
watch(() => props.locale, () => selectModule(null));
</script>

<template>
  <StateBlock v-if="summaries.isPending.value" state="loading" />
  <StateBlock v-else-if="summaries.error.value" state="error" :message="errorMessage(summaries.error.value)"
    :action-label="t('common.retry')" @action="summaries.refetch()" />
  <StateBlock v-else-if="!modules.length" :title="t('admin.translations.empty')" />
  <UiAccordion v-else :items="modules" :model-value="module" @update:model-value="selectModule">
    <template v-for="entry in modules" :key="entry.id" #[entry.id]>
      <UiAccordion v-if="module === entry.id" :items="entry.groups" :model-value="group" @update:model-value="selectGroup">
        <template v-for="item in entry.groups" :key="item.id" #[item.id]>
          <template v-if="group === item.id">
            <StateBlock v-if="details.isPending.value" state="loading" />
            <StateBlock v-else-if="details.error.value" state="error" :message="errorMessage(details.error.value)"
              :action-label="t('common.retry')" @action="details.refetch()" />
            <ul v-else class="space-y-3" data-test="translation-enum-cases">
              <li v-for="enumCase in details.data.value?.data.cases" :key="enumCase.name" class="min-w-0 space-y-3 rounded-lg border border-subtle p-3">
                <div class="flex flex-wrap items-center gap-2">
                  <UiBadge :variant="enumCase.color">
                    <UiIcon v-if="enumCase.icon" :name="enumCase.icon" />
                    <bdi>{{ enumCase.name }}</bdi>
                  </UiBadge>
                  <code class="wrap-anywhere text-sm"><bdi>{{ enumCase.value }}</bdi></code>
                  <UiBadge :variant="statusTone(enumCase.status)">{{ statusLabel(enumCase.status) }}</UiBadge>
                </div>
                <p :lang="locale" dir="auto" class="wrap-anywhere">{{ enumCase.label ?? t('admin.translations.noValue') }}</p>
                <p v-if="enumCase.description" :lang="locale" dir="auto" class="whitespace-pre-wrap wrap-anywhere text-sm text-secondary">{{ enumCase.description }}</p>
                <bdi class="block break-all text-sm text-secondary">{{ enumCase.translation_key }}</bdi>
                <p class="text-sm text-secondary">{{ coverage(enumCase.translated_languages, enumCase.total_languages) }}</p>
                <p v-if="enumCase.missing_languages.length" class="text-sm text-secondary">
                  {{ t('admin.translations.missingLanguages', undefined, { languages: enumCase.missing_languages.join(', ') }) }}
                </p>
                <UiRegion layout="actions">
                  <UiButton icon="edit" variant="secondary" size="sm" :loading="loadingKey === enumCase.translation_key" :disabled="Boolean(loadingKey)"
                    :aria-label="t('admin.translations.openKey', undefined, { key: enumCase.translation_key })" @click="emit('edit', enumCase.translation_key)">
                    {{ t('admin.translations.editLabel') }}
                  </UiButton>
                  <UiButton icon="edit" v-if="enumCase.description_key" variant="secondary" size="sm" :loading="loadingKey === enumCase.description_key"
                    :disabled="Boolean(loadingKey)" :aria-label="t('admin.translations.openKey', undefined, { key: enumCase.description_key })"
                    @click="emit('edit', enumCase.description_key)">{{ t('admin.translations.editDescription') }}</UiButton>
                </UiRegion>
              </li>
            </ul>
          </template>
        </template>
      </UiAccordion>
    </template>
  </UiAccordion>
</template>
