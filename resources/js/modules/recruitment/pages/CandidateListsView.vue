<script setup>
import UiText from '@/components/ui/UiText.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiRecordList from '@/components/data-display/UiRecordList.vue';
import { pagePath } from '../../../router/pagePath.ts';
import * as apiRoutes from '@/generated/apiRoutes';

import UiForm from '@/components/forms/UiForm.vue';
import { ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { FormField, FormInput } from '@/components/forms';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import CandidateSummary from '@/components/candidates/CandidateSummary.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import WorkspaceStatus from '@/components/feedback/WorkspaceStatus.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import OperationNotice from '@/components/feedback/OperationNotice.vue';
import { panel, useOperation, useWorkspaceData } from '@/composables/employerWorkspace';
import { useLanguageStore } from '@/stores/language';
import { addCandidateListMembers, createCandidateList, deleteCandidateList, removeCandidateListMember } from '../api/workspace';

const route = useRoute();
const { text: t } = useLanguageStore();
const listPage = ref(1);
const memberPage = ref(1);
const selectedList = ref(null);
const deleting = ref(null);
const removedMember = ref(null);
const name = ref('');
const { saving, notice, problem, errors, submit } = useOperation();
const { data: lists, meta, params, scoped, loading, error, errorState, load } = useWorkspaceData(apiRoutes.audienceEmployerCandidateListsIndex(), {
    filters: () => ({ page: listPage.value }),
});
const members = useWorkspaceData(() => selectedList.value ? apiRoutes.audienceEmployerCandidateListsShow(selectedList.value.id) : null, {
    filters: () => ({ page: memberPage.value }),
});

watch(() => route.query.company_id, () => {
    listPage.value = 1;
    selectedList.value = null;
    removedMember.value = null;
    deleting.value = null;
    name.value = '';
    notice.value = '';
    problem.value = '';
});

function selectList(list) {
    removedMember.value = null;
    selectedList.value = list;
    memberPage.value = 1;
}

function create() {
    const company = route.query.company_id;
    submit(async () => {
        const { data } = await createCandidateList({ name: name.value }, { params: params.value });
        if (route.query.company_id !== company) return;
        selectList(data);
        name.value = '';
        await load();
    }, t('candidate.search.listCreated'));
}

function removeList() {
    const list = deleting.value;
    const company = route.query.company_id;
    if (!list) return;
    submit(async () => {
        await deleteCandidateList(list.id, { params: params.value });
        if (route.query.company_id !== company) return;
        if (selectedList.value?.id === list.id) selectedList.value = null;
        deleting.value = null;
        if (listPage.value > 1 && lists.value?.length === 1) listPage.value--;
        else await load();
    });
}

function removeMember(candidate) {
    const list = selectedList.value;
    if (!list) return;
    submit(async () => {
        await removeCandidateListMember(list.id, candidate.id, { params: params.value });
        if (selectedList.value !== list) return;
        removedMember.value = candidate;
        if (memberPage.value > 1 && members.data.value?.length === 1) memberPage.value--;
        else await members.load();
    });
}
function undoRemoval() {
    const list = selectedList.value;
    const member = removedMember.value;
    if (!member || !list) return;
    submit(async () => {
        await addCandidateListMembers(list.id, { candidate_ids: [member.id] }, { params: params.value });
        if (selectedList.value !== list) return;
        removedMember.value = null;
        if (memberPage.value === 1) await members.load();
        else memberPage.value = 1;
    }, t('candidate.search.listSaved'));
}
</script>

<template>
  <PageHeader :title="t('candidate.search.lists')" :description="t('candidate.search.listIntro')">
    <template #actions>
      <UiButton icon="candidate-search" :to="scoped(pagePath('employer.candidate-search'))" variant="secondary">{{ t('navigation.employer.candidate-search') }}</UiButton>
      <UiButton icon="favorites" :to="scoped(pagePath('employer.favorite-candidates'))" variant="secondary">{{ t('navigation.employer.favorite-candidates') }}</UiButton>
    </template>
  </PageHeader>
  <OperationNotice :notice="notice" :problem="problem" />
  <UiRegion class="grid min-w-0 items-start gap-4" :class="{ 'lg:grid-cols-3': selectedList }">
    <UiRegion as="section" :class="panel" class="min-w-0">
      <UiForm validation-route="audience.employer.candidate-lists.store" class="grid gap-3 border-b border-subtle pb-4" @submit="create">
        <FormField name="name" icon="profile" id="candidate-list-name" :label="t('candidate.search.listName')" :error="errors.name">
          <FormInput v-model.trim="name" maxlength="150" required />
        </FormField>
        <UiButton icon="add" type="submit" class="justify-self-start" :loading="saving" :loading-label="t('common.ui.loading')">{{ t('candidate.search.createList') }}</UiButton>
      </UiForm>
      <UiRegion class="mt-4">
        <WorkspaceStatus :loading="loading" :error="error" :error-state="errorState" @retry="load">
          <UiRecordList v-if="lists?.length" class="grid gap-2" :items="lists"
            item-class="flex flex-wrap items-center gap-1" v-slot="{ item: list }">
            <UiButton icon="list-details" class="min-w-0 flex-1 justify-start wrap-anywhere text-start"
              :aria-pressed="selectedList?.id === list.id" :variant="selectedList?.id === list.id ? 'secondary' : 'ghost'"
              @click="selectList(list)">{{ list.name }}</UiButton>
            <UiButton icon="delete" variant="ghost" :aria-label="t('common.actions.removeNamed', undefined, { name: list.name })"
              aria-haspopup="dialog" @click="problem = ''; deleting = list">{{ t('common.ui.remove') }}</UiButton>
          </UiRecordList>
          <StateBlock v-else :title="t('candidate.search.noLists')" />
          <UiPagination class="mt-4" :page="listPage" :last-page="meta.last_page ?? 1" size="md" compact @update:page="listPage = $event" />
        </WorkspaceStatus>
      </UiRegion>
    </UiRegion>
    <UiRegion as="section" layout="flow" v-if="selectedList" :class="panel" class="lg:col-span-2" :aria-label="selectedList.name">
      <UiHeading class="wrap-anywhere">{{ selectedList.name }}</UiHeading>
      <UiRegion v-if="removedMember" layout="actions" role="status">
        <UiText as="span" inherit>{{ t('confirmation.hiring.memberRemoved', undefined, { name: removedMember.name }) }}</UiText>
        <UiButton icon="undo" variant="secondary" :disabled="saving" @click="undoRemoval">{{ t('editor.undo') }}</UiButton>
      </UiRegion>
      <WorkspaceStatus :loading="members.loading.value" :error="members.error.value" :error-state="members.errorState.value" @retry="members.load">
        <UiRecordList v-if="members.data.value?.length" class="divide-y divide-subtle" :items="members.data.value"
          item-class="flex min-w-0 flex-wrap items-start gap-2" v-slot="{ item: candidate }">
          <CandidateSummary :candidate="candidate" class="min-w-0 flex-1 wrap-anywhere" />
          <UiButton icon="delete" class="m-2" variant="ghost" :aria-label="t('common.actions.removeNamed', undefined, { name: candidate.name })"
            :disabled="saving" @click="removeMember(candidate)">{{ t('common.ui.remove') }}</UiButton>
        </UiRecordList>
        <StateBlock v-else :title="t('candidate.search.emptyList')" />
        <UiPagination :page="memberPage" :last-page="members.response.value?.last_page ?? 1" size="md" compact @update:page="memberPage = $event" />
      </WorkspaceStatus>
    </UiRegion>
  </UiRegion>
  <UiConfirmDialog :open="deleting !== null" :title="t('common.actions.removeNamed', undefined, { name: deleting?.name })"
    :description="t('confirmation.hiring.removeList')" :error="problem" confirm-icon="delete"
    :confirm-label="t('common.ui.remove')" :cancel-label="t('editor.cancel')" :close-on-confirm="false"
    :loading="saving" @update:open="!$event && (deleting = null)" @confirm="removeList" />
</template>
