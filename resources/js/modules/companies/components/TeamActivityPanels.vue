<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import * as apiRoutes from '@/generated/apiRoutes';

import UiHeading from '@/components/ui/UiHeading.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import { CompanyInvitationStatus } from '@/generated/enums';
import { ref, watch } from 'vue';
import { useLanguageStore } from '@/stores/language';
import { revokeCompanyInvitation } from '@/modules/companies/api';
import { formatDate, panel, useOperation, useWorkspaceData } from '@/composables/employerWorkspace';
import UiPagination from '@/components/navigation/UiPagination.vue';
import WorkspaceStatus from '@/components/feedback/WorkspaceStatus.vue';
import OperationNotice from '@/components/feedback/OperationNotice.vue';
import UiButton from '@/components/ui/UiButton.vue';

const props = defineProps({ revision: { type: Number, required: true } });
const { text: t } = useLanguageStore();
const invitationPage = ref(1);
const historyPage = ref(1);
const invitations = useWorkspaceData(apiRoutes.audienceEmployerTeamInvitationsIndex(), { filters: () => ({ page: invitationPage.value }) });
const history = useWorkspaceData(apiRoutes.audienceEmployerTeamHistory(), { filters: () => ({ page: historyPage.value }) });
const { saving, notice, problem, submit } = useOperation();
const statuses = {
    [CompanyInvitationStatus.Pending]: 'employer.team.pending',
    [CompanyInvitationStatus.Accepted]: 'employer.team.accepted',
    [CompanyInvitationStatus.Revoked]: 'employer.team.revoked',
    [CompanyInvitationStatus.Expired]: 'employer.team.expired',
};
const actions = {
    'team.added': 'employer.ui.team-membership-saved', 'team.invited': 'employer.team.invitedEvent',
    'team.invitation_revoked': 'employer.team.revokedEvent', 'team.invitation_accepted': 'employer.team.acceptedEvent',
    'team.updated': 'employer.team.updatedEvent', 'team.ownership_transferred': 'employer.team.ownerEvent',
};

watch(() => props.revision, () => {
    invitations.load();
    history.load();
});

function revoke(invitation) {
    submit(async () => {
        await revokeCompanyInvitation(invitation.id, { params: invitations.params.value });
        await Promise.all([invitations.load(), history.load()]);
    }, t('employer.team.revokedEvent'));
}
</script>

<template>
  <UiRegion layout="pair">
    <section :class="panel" class="space-y-3">
      <UiHeading as="h2" class="text-section-heading">{{ t('employer.team.invitations') }}</UiHeading>
      <WorkspaceStatus :loading="invitations.loading.value" :error="invitations.error.value" :error-state="invitations.errorState.value" @retry="invitations.load">
        <p v-if="!invitations.data.value?.length" class="text-secondary">{{ t('employer.team.noInvitations') }}</p>
        <ul v-else class="divide-y divide-subtle">
          <li v-for="invitation in invitations.data.value" :key="invitation.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
            <div class="min-w-0 wrap-anywhere">
              <p class="font-medium">{{ invitation.email }}</p>
              <p class="text-sm text-secondary">{{ t(statuses[invitation.status]) }} · {{ formatDate(invitation.expires_at) }}</p>
            </div>
            <UiButton icon="reject" v-if="invitation.status === CompanyInvitationStatus.Pending" variant="secondary" :disabled="saving" @click="revoke(invitation)">{{ t('employer.team.revoke') }}</UiButton>
          </li>
        </ul>
        <UiPagination class="mt-4" :page="invitations.meta.value.current_page ?? invitationPage" :last-page="invitations.meta.value.last_page" size="md" compact @update:page="invitationPage = $event" />
        <OperationNotice :notice="notice" :problem="problem" />
      </WorkspaceStatus>
    </section>
    <section :class="panel" class="space-y-3">
      <UiHeading as="h2" class="text-section-heading">{{ t('employer.team.history') }}</UiHeading>
      <WorkspaceStatus :loading="history.loading.value" :error="history.error.value" :error-state="history.errorState.value" @retry="history.load">
        <p v-if="!history.data.value?.length" class="text-secondary">{{ t('employer.team.noHistory') }}</p>
        <ol v-else class="divide-y divide-subtle">
          <li v-for="entry in history.data.value" :key="entry.id" class="wrap-anywhere py-2">
            <p class="font-medium">{{ t(actions[entry.action] ?? 'employer.team.updatedEvent') }}</p>
            <p v-if="entry.subject" class="text-sm text-strong">{{ entry.subject }}</p>
            <div class="flex items-center gap-2 text-sm text-secondary">
              <UiAvatar v-if="entry.actor" :name="entry.actor" :src="entry.actor_avatar_url" :size="24" decorative />
              <span>{{ [entry.actor, formatDate(entry.created_at)].filter(Boolean).join(' · ') }}</span>
            </div>
          </li>
        </ol>
        <UiPagination class="mt-4" :page="history.meta.value.current_page ?? historyPage" :last-page="history.meta.value.last_page" size="md" compact @update:page="historyPage = $event" />
      </WorkspaceStatus>
    </section>
  </UiRegion>
</template>
