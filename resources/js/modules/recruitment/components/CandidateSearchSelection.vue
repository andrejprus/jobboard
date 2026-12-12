<script setup>
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import UiCard from '@/components/ui/UiCard.vue';
import * as apiRoutes from '@/generated/apiRoutes';

import { pagePath } from '../../../router/pagePath.ts';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { onScopeDispose, ref, watch } from 'vue';
import { useOperation, useWorkspaceData } from '@/composables/employerWorkspace';
import { useLanguageStore } from '@/stores/language';
import { useRoute } from 'vue-router';
import UiModal from '@/components/overlays/UiModal.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiLink from '@/components/ui/UiLink.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import WorkspaceStatus from '@/components/feedback/WorkspaceStatus.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import OperationNotice from '@/components/feedback/OperationNotice.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { errorMessage } from '@/localization/apiErrors';
import { addCandidateListMembers, findCompanyCandidates } from '../api/workspace';

const props = defineProps({ ids: { type: Array, required: true } });
const { text: t } = useLanguageStore();
const route = useRoute();
const compareOpen = ref(false);
const saveOpen = ref(false);
const comparing = ref(false);
const comparisonError = ref('');
const compared = ref([]);
const listPage = ref(1);
const listCandidates = ref([]);
const result = ref('');
const { saving, problem, notice, submit } = useOperation();
const { data: lists, meta, params, scoped, loading, error, errorState, load } = useWorkspaceData(
    () => saveOpen.value ? apiRoutes.audienceEmployerCandidateListsIndex() : null,
    { filters: () => ({ page: listPage.value }) },
);
let lookup;

async function compare() {
    lookup?.abort();
    lookup = new AbortController();
    const { signal } = lookup;
    compareOpen.value = true;
    comparing.value = true;
    comparisonError.value = '';
    compared.value = [];
    try {
        const response = await findCompanyCandidates({ params: { ...params.value, compare_ids: props.ids }, signal });
        if (!signal.aborted) compared.value = response.data;
    } catch (issue) {
        if (!signal.aborted) comparisonError.value = errorMessage(issue);
    } finally {
        if (!signal.aborted) comparing.value = false;
    }
}

async function addToList(id) {
    const company = route.query.company_id;
    await submit(async () => {
        await addCandidateListMembers(id, { candidate_ids: listCandidates.value }, { params: params.value });
        if (route.query.company_id === company) {
            saveOpen.value = false;
            result.value = t('candidate.search.listSaved');
        }
    });
}

function openLists(ids = props.ids) {
    listCandidates.value = [...ids];
    problem.value = '';
    result.value = '';
    listPage.value = 1;
    saveOpen.value = true;
}

watch(compareOpen, (next) => {
    if (!next) lookup?.abort();
});
watch([() => route.query.company_id, () => props.ids.length], ([, count], [previousCompany]) => {
    const companyChanged = route.query.company_id !== previousCompany;
    if (!count || companyChanged) {
        compareOpen.value = false;
    }
    if (companyChanged) {
        saveOpen.value = false;
        result.value = '';
    }
});
defineExpose({ openLists });
onScopeDispose(() => lookup?.abort());
</script>

<template>
  <div class="flex flex-wrap items-center gap-2">
    <span v-if="ids.length" role="status" class="text-sm text-secondary">{{ t('candidate.search.selected', undefined, { count: ids.length }) }}</span>
    <UiButton icon="comparison" variant="secondary" :disabled="ids.length < 2" @click="compare">{{ t('candidate.search.compare') }}</UiButton>
    <UiButton icon="add" variant="secondary" :disabled="!ids.length" @click="openLists()">{{ t('candidate.search.addToList') }}</UiButton>
    <OperationNotice :notice="result" />
  </div>

  <UiModal v-model:open="compareOpen" :title="t('candidate.search.compare')" :close-label="t('common.ui.close')" size="xl">
    <WorkspaceStatus :loading="comparing" :error="comparisonError" @retry="compare">
      <p v-if="compared.length < ids.length" class="mb-3 text-sm text-secondary" role="status">{{ t('candidate.search.selectionUnavailable') }}</p>
      <div v-if="compared.length" class="grid gap-3" :class="{ 'md:grid-cols-2': compared.length > 1 }">
        <UiCard variant="surface" as="article" v-for="candidate in compared" :key="candidate.id" class="ui-section-flow wrap-anywhere p-4">
          <UiHeading as="h3" class="flex items-center gap-2 font-semibold text-strong">
            <UiAvatar :name="candidate.name" :src="candidate.profile?.avatar_url ?? candidate.profile?.avatar ?? candidate.avatar_url" :size="48" decorative />
            <UiLink :to="scoped(pagePath('employer.candidate-detail', { id: candidate.id }))" purpose="record">{{ candidate.name }}</UiLink>
          </UiHeading>
          <dl class="grid gap-2 text-sm">
            <UiDescriptionItem v-if="candidate.profile?.headline" icon="document" :label="t('candidate.profile.headline')" term-class="font-medium text-strong" value-class="text-secondary">
                {{ candidate.profile.headline }}
            </UiDescriptionItem>
            <UiDescriptionItem v-if="candidate.profile?.profession_label || candidate.profile?.profession" icon="jobs" :label="t('candidate.search.profession')" term-class="font-medium text-strong" value-class="text-secondary">
                {{ candidate.profile.specialization_label || candidate.profile.profession_label || candidate.profile.profession }}
            </UiDescriptionItem>
            <UiDescriptionItem v-if="candidate.profile?.specialization" icon="jobs" :label="t('candidate.profile.specialization')" term-class="font-medium text-strong" value-class="text-secondary">
                {{ candidate.profile.specialization }}
            </UiDescriptionItem>
            <UiDescriptionItem v-if="candidate.profile?.qualification" icon="skills" :label="t('candidate.search.qualification')" term-class="font-medium text-strong" value-class="text-secondary">
                {{ candidate.profile.qualification }}
            </UiDescriptionItem>
            <UiDescriptionItem v-if="candidate.profile?.experience_years != null" icon="calendar" :label="t('candidate.profile.yearsOfExperience')" term-class="font-medium text-strong" value-class="text-secondary">
                {{ candidate.profile.experience_years }}
            </UiDescriptionItem>
            <UiDescriptionItem v-if="candidate.profile?.city || candidate.profile?.country" icon="location" :label="t('common.ui.location')" term-class="font-medium text-strong" value-class="text-secondary">
                <UiFlagLabel :code="candidate.country_code ?? candidate.profile.country" :label="[candidate.profile.city, candidate.profile.country].filter(Boolean).join(', ')" />
            </UiDescriptionItem>
            <UiDescriptionItem v-if="candidate.skills?.length" icon="jobs" :label="t('components.ui.professional-skills')" term-class="font-medium text-strong" value-class="text-secondary">
                {{ candidate.skills.map(({ name }) => name).join(', ') }}
            </UiDescriptionItem>
          </dl>
        </UiCard>
      </div>
    </WorkspaceStatus>
  </UiModal>

  <UiModal v-model:open="saveOpen" :title="t('candidate.search.addToList')" :close-label="t('common.ui.close')" :busy="saving">
    <OperationNotice :notice="notice" :problem="problem" />
    <WorkspaceStatus :loading="loading" :error="error" :error-state="errorState" @retry="load">
      <ul v-if="lists?.length" class="grid gap-2">
        <li v-for="list in lists" :key="list.id">
          <UiButton icon="add" class="w-full justify-start wrap-anywhere text-start" variant="secondary" :disabled="saving" @click="addToList(list.id)">{{ list.name }}</UiButton>
        </li>
      </ul>
      <StateBlock v-else :title="t('candidate.search.noLists')" />
      <UiPagination class="mt-4" :page="listPage" :last-page="meta.last_page ?? 1" size="md" compact @update:page="listPage = $event" />
    </WorkspaceStatus>
    <template #footer>
      <UiButton :to="scoped(pagePath('employer.candidate-lists'))" icon="clipboard" variant="secondary" size="sm">{{ t('candidate.search.lists') }}</UiButton>
    </template>
  </UiModal>
</template>
