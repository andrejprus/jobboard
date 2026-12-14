<script setup>
import { useOptionSearch } from '@/components/forms/useOptionSearch';
import { searchDebounceMs } from '@/composables/searchDebounce';
import { listEmployerJobs } from '@/modules/jobs/api';
import { useCompanyChanges } from '@/components/companies/useCompanyChanges';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import UiRecordList from '@/components/data-display/UiRecordList.vue';
import * as apiRoutes from '@/generated/apiRoutes';
import UiForm from '@/components/forms/UiForm.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import { FormCheckbox } from '@/components/forms';
import { CompanyMembershipStatus, CompanyPermission, TeamMemberRole } from '@/generated/enums';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormMultiSelect from '@/components/forms/FormMultiSelect.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import { useFieldValidation } from '@/components/forms/validationErrors';
import { inviteCompanyMember, loadTeamDepartments, transferCompanyOwnership, updateCompanyMember } from '@/modules/companies/api';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { computed, inject, nextTick, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import UiButton from '@/components/ui/UiButton.vue';
import UiLink from '@/components/ui/UiLink.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import TeamActivityPanels from '../components/TeamActivityPanels.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import OperationNotice from '../../../components/feedback/OperationNotice.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import WorkspaceStatus from '../../../components/feedback/WorkspaceStatus.vue';
import { humanize, panel, useWorkspaceData } from '../../../composables/employerWorkspace';
import TeamMemberSummary from '../components/TeamMemberSummary.vue';

const page = ref(1);
const { data, meta, response, loading, error, errorState, load, params } = useWorkspaceData(apiRoutes.audienceEmployerTeamIndex(), { filters: () => ({ page: page.value }) });
const company = inject('selectedEmployerCompany', ref(null));
const { saving, notice, problem, errors, submit, submitChange, confirmation } = useCompanyChanges();
const validation = useFieldValidation(errors);
const router = useRouter();
const route = useRoute();
const auth = useAuthStore();
const clipboardAvailable = typeof navigator.clipboard?.writeText === 'function';
const language = useLanguageStore();
const { text: uiText } = language;
const editing = ref(null);
const invitationCode = ref('');
const invitationLink = new URL(router.resolve({ name: 'company-invitation' }).href, window.location.origin).href;
const revision = ref(0);
const selectedTransfer = ref(null);
const selectedAssignment = ref(null);
const assignmentPage = ref(1);
const assignment = useWorkspaceData(() => selectedAssignment.value ? apiRoutes.audienceEmployerTeamAssignments(selectedAssignment.value.id) : null, {
    filters: () => ({ page: assignmentPage.value }),
});
const departments = ref([]);
const departmentPage = ref(1);
const nextDepartmentPage = ref(null);
const loadingDepartments = ref(false);
const emptyMember = () => ({
    email: '', role: TeamMemberRole.Recruiter, position: '', department_id: null, location_id: null, job_ids: [], permissions: [],
    membership_status: CompanyMembershipStatus.Active, revoke_contact_consent: false,
});
const form = reactive(emptyMember());
const statusLabel = (value) => uiText(`enums.company_membership_status.${value}.label`);
const roleLabel = (value) => uiText(`enums.team_member_role.${value}.label`, humanize(value));
const membershipOptions = computed(() => Object.values(CompanyMembershipStatus)
    .filter((value) => value !== CompanyMembershipStatus.Invited).map((value) => ({ value, label: statusLabel(value) })));
const editingMember = computed(() => data.value?.find((member) => member.id === editing.value));
const jobTerm = ref('');
const choosingJobs = ref(false);
const jobCompany = computed(() => params.value.company_id ?? company.value?.id);
const jobChoices = useOptionSearch([choosingJobs, jobTerm, jobCompany, () => auth.user?.id, () => language.current], () => {
    if (!choosingJobs.value) return;
    const search = jobTerm.value.trim() || undefined;
    const companyId = jobCompany.value;
    return {
        delay: search ? searchDebounceMs : 0,
        async fetch(signal, page) {
            const result = await listEmployerJobs({ signal, params: { company_id: companyId, per_page: 50, search, page } });
            return { items: result.data, last: result.meta.last_page };
        },
    };
});
const selectedJobs = ref([]);
watch([editing, jobCompany, () => auth.user?.id], () => {
    selectedJobs.value = [];
    jobTerm.value = '';
    choosingJobs.value = false;
});
const assignedJobOptions = computed(() => {
    const selected = new Set(form.job_ids);
    const retained = [...(editingMember.value?.jobs ?? []), ...selectedJobs.value].filter(job => selected.has(job.id));
    const jobs = [...retained, ...jobChoices.rows.value];
    return [...new Map(jobs.map(({ id, title }) => [id, { value: id, label: title }])).values()];
});
function assignJobs(ids) {
    selectedJobs.value = assignedJobOptions.value.filter(row => ids.includes(row.value))
        .map(row => ({ id: row.value, title: row.label }));
    form.job_ids = ids;
}
const roleOptions = computed(() => Object.values(TeamMemberRole)
    .filter((value) => response.value?.roles?.includes(value))
    .map((value) => ({ value, label: roleLabel(value) })));
const permissionLabel = value => uiText('enums.company_permission.' + value.replaceAll('.', '_') + '.label');
const permissionOptions = computed(() => Object.values(CompanyPermission)
    .filter((value) => response.value?.permissions?.includes(value))
    .map((value) => ({ value, label: permissionLabel(value) })));
const availableDepartments = computed(() => {
    const current = data.value?.find((member) => member.id === editing.value);
    return current?.department_id && !departments.value.some(({ id }) => id === current.department_id)
        ? [...departments.value, { id: current.department_id, name: current.department_name }] : departments.value;
});

async function loadDepartments() {
    if (loadingDepartments.value) return;
    const target = params.value.company_id;
    const selectedPage = departmentPage.value;
    loadingDepartments.value = true;
    try {
        const result = await loadTeamDepartments({ params: { ...params.value, page: selectedPage } });
        if (target !== params.value.company_id || selectedPage !== departmentPage.value) return;
        departments.value = [...departments.value, ...result.data];
        nextDepartmentPage.value = result.meta.current_page < result.meta.last_page ? result.meta.current_page + 1 : null;
        departmentPage.value = nextDepartmentPage.value ?? 1;
    } catch (failure) {
        await submit(() => Promise.reject(failure));
    } finally {
        loadingDepartments.value = false;
    }
}

function edit(member) {
    editing.value = member?.id ?? null;
    Object.assign(form, member
        ? { email: member.user.email, role: member.role, position: member.position, department_id: member.department_id, location_id: member.location_id,
            job_ids: member.jobs.map((job) => job.id), permissions: [...member.permissions],
            membership_status: membershipStatus(member),
            revoke_contact_consent: false }
        : emptyMember());
    if (member) nextTick(() => document.getElementById('team-member-editor')?.focus());
}

watch(() => route.query.company_id, () => {
    page.value = 1;
    invitationCode.value = '';
    departments.value = [];
    departmentPage.value = 1;
    nextDepartmentPage.value = null;
    selectedAssignment.value = null;
    selectedTransfer.value = null;
    edit(null);
});

function membershipStatus(member) {
    return member.membership_status ?? (member.active ? CompanyMembershipStatus.Active : CompanyMembershipStatus.Inactive);
}

function assignmentChanges(before, after, label) {
    const previous = new Set(before);
    const current = new Set(after);
    return [
        ...before.filter(key => !current.has(key)).map(key => '− ' + label(key)),
        ...after.filter(key => !previous.has(key)).map(key => '+ ' + label(key)),
    ];
}

const accessChanges = computed(() => {
    const member = editingMember.value;
    if (!member) return [];
    const changes = [];
    if (member.role !== form.role) changes.push(roleLabel(member.role) + ' → ' + roleLabel(form.role));
    const status = membershipStatus(member);
    if (status !== form.membership_status) changes.push(statusLabel(status) + ' → ' + statusLabel(form.membership_status));
    if (form.revoke_contact_consent) changes.push(uiText('company.manager.revokeContactConsent'));
    const titles = new Map(member.jobs.map(({ id, title }) => [id, title]));
    for (const { value, label } of assignedJobOptions.value) titles.set(value, label);
    return [
        ...changes, ...assignmentChanges(member.permissions, form.permissions, permissionLabel),
        ...assignmentChanges(member.jobs.map(job => job.id), form.job_ids, id => titles.get(id) ?? uiText('common.ui.vacancy')),
    ];
});

function save() {
    const editingId = editing.value;
    const selection = params.value;
    const member = editingMember.value;
    if (editingId && !member) return;
    const prompt = accessChanges.value.length ? () => ({
        title: uiText('employer.ui.edit-access'),
        description: [company.value?.name, member.user.name, ...accessChanges.value].filter(Boolean).join(' · '),
        confirmLabel: uiText('employer.ui.save-membership'), confirmIcon: 'security',
    }) : null;
    submitChange(prompt, async () => {
        const { email, membership_status, location_id, revoke_contact_consent, ...values } = form;
        if (editingId) {
            const profile = revoke_contact_consent ? { is_public_contact: false } : {};
            await updateCompanyMember(editingId, { ...values, membership_status, location_id, ...profile }, { params: selection });
        } else {
            const { data: invitation } = await inviteCompanyMember({ ...values, email }, { params: selection });
            if (selection.company_id !== params.value.company_id) return;
            invitationCode.value = invitation.token;
        }
        if (selection.company_id !== params.value.company_id) return;
        edit(null);
        revision.value++;
        await load();
    }, uiText(editingId ? 'employer.ui.team-membership-saved' : 'employer.team.invitedEvent'));
}

function copyInvitation() {
    submit(async () => navigator.clipboard.writeText(`${invitationLink}\n${invitationCode.value}`), uiText('employer.team.invitationCopied'));
}

function openAssignments(member) {
    assignmentPage.value = 1;
    selectedAssignment.value = member;
}

function transfer() {
    submit(async () => {
        await transferCompanyOwnership(selectedTransfer.value.id, { params: params.value });
        selectedTransfer.value = null;
        window.dispatchEvent(new Event('employer-companies-updated'));
        await router.replace({ name: 'employer.dashboard' });
    });
}
</script>

<template>
  <PageHeader :title="uiText('employer.ui.hiring-team')" :description="uiText('employer.team.intro')" />
  <WorkspaceStatus layout="list" :loading="loading" :error="error" :error-state="errorState" @retry="load">
    <UiRegion layout="sidebar" v-if="data">
      <UiRegion as="section" :class="panel" aria-labelledby="team-members">
        <UiHeading as="h2" id="team-members" class="mb-3 ui-editor-heading"><UiIcon name="team" decorative />{{ uiText('employer.ui.members') }}</UiHeading>
        <UiText inherit v-if="response.owner" class="mb-2 flex items-center gap-3 rounded-lg bg-canvas px-3 py-2 text-sm">
          <UiAvatar :name="response.owner.user.name" :src="response.owner.user.avatar_url" :size="40" decorative />
          <UiText as="span" inherit class="min-w-0 wrap-anywhere"><UiText as="strong" inherit>{{ response.owner.user.name }}</UiText> {{ uiText('employer.ui.company-owner') }}</UiText>
        </UiText>
        <UiRecordList class="divide-y divide-subtle" :items="data"
          item-class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm" v-slot="{ item: member }">
          <TeamMemberSummary :member="member" :role-label="roleLabel" :status-label="statusLabel" />
          <UiRegion layout="actions">
            <UiButton icon="team" v-if="member.assigned_candidates_count" variant="secondary" @click="openAssignments(member)">
              {{ uiText('employer.team.assignments') }} ({{ member.assigned_candidates_count }})
            </UiButton>
            <UiButton variant="secondary" v-if="member.user_id !== auth.user?.id && (response.can_transfer || member.role !== TeamMemberRole.CompanyAdministrator)"
              icon="security" :disabled="saving" @click="edit(member)">{{ uiText('employer.ui.edit-access') }}</UiButton>
            <UiButton icon="team" v-if="response.can_transfer && member.active && member.role === TeamMemberRole.CompanyAdministrator" variant="secondary"
              aria-haspopup="dialog" @click="problem = ''; selectedTransfer = member">{{ uiText('employer.team.transfer') }}</UiButton>
          </UiRegion>
        </UiRecordList>
        <UiPagination class="mt-4" :page="meta.current_page ?? page" :last-page="meta.last_page" size="md" compact @update:page="page = $event" />
      </UiRegion>

      <UiForm :validation-route="editing ? 'audience.employer.team.update' : 'audience.employer.team.store'" :validation-values="form" :class="panel" class="ui-editor-form" aria-labelledby="team-member-editor" @submit="save">
        <FormErrorSummary :errors="errors" focus-on-error />
        <UiHeading as="h2" id="team-member-editor" tabindex="-1" class="scroll-mt-20 ui-editor-heading">
          <UiIcon :name="editing ? 'security' : 'send'" decorative />
          {{ editing ? uiText('employer.ui.edit-membership') : uiText('employer.team.invite') }}
        </UiHeading>
        <FormField :label="uiText('employer.ui.employer-email')" required name="email" :error="validation.messages('email')" :loading="saving">
          <FormInput v-model="form.email" type="email" :readonly="Boolean(editing)" />
        </FormField>
        <FormField name="role" :label="uiText('common.ui.role')" :error="validation.messages('role')" :loading="saving" required>
          <FormSelect v-model="form.role" :options="roleOptions" />
        </FormField>
        <FormField :label="uiText('employer.ui.position')" name="position" :error="validation.messages('position')" :loading="saving">
          <FormInput v-model="form.position" type="text" maxlength="150" />
        </FormField>
        <FormField :label="uiText('employer.team.department')" name="department_id" :error="validation.messages('department_id')" :loading="saving">
          <FormSelect searchable v-model="form.department_id" :placeholder="uiText('employer.team.noDepartment')" :empty-value="null"
            :options="availableDepartments" />
        </FormField>
        <UiButton icon="refresh" v-if="!departments.length || nextDepartmentPage" variant="secondary" :disabled="loadingDepartments"
          @click="loadDepartments">{{ uiText('employer.team.loadDepartments') }}</UiButton>
        <FormField :label="uiText('employer.ui.assigned-vacancies')" name="job_ids" :error="validation.messages('job_ids')" :loading="saving">
          <FormMultiSelect searchable icon="jobs" :model-value="form.job_ids" :options="assignedJobOptions" :filter="false"
            :options-loading="jobChoices.loading.value" :options-failed="jobChoices.failed.value" :has-more="jobChoices.hasMore.value"
            maxlength="150" @search="jobTerm = $event" @open="choosingJobs = true" @close="choosingJobs = false"
            @more="jobChoices.loadMore" @retry="jobChoices.retry" @update:model-value="assignJobs" />
        </FormField>
        <FormField name="permissions" :label="uiText('employer.ui.additional-permissions')" :error="validation.messages('permissions')" :loading="saving">
          <FormMultiSelect v-model="form.permissions" :options="permissionOptions" :size="4" />
        </FormField>
        <FormField v-if="editing" name="location_id" :label="uiText('company.manager.field.location_id')"
          :error="validation.messages('location_id')" :loading="saving">
          <FormSelect searchable v-model="form.location_id" :options="response.office_options ?? []" :placeholder="uiText('company.manager.select')" />
        </FormField>
        <FormField v-if="editing" name="membership_status" :label="uiText('company.manager.membershipStatus')"
          :error="validation.messages('membership_status')" :loading="saving">
          <FormSelect v-model="form.membership_status" :options="membershipOptions" :clearable="false" />
        </FormField>
        <FormField v-if="editingMember?.is_public_contact" name="revoke_contact_consent" :loading="saving">
          <FormCheckbox icon="security" v-model="form.revoke_contact_consent" :label="uiText('company.manager.revokeContactConsent')" />
        </FormField>
        <OperationNotice :notice="notice" :problem="problem" />
        <UiRegion class="ui-editor-actions">
          <UiButton v-if="editing" icon="close" variant="secondary" :disabled="saving" @click="edit(null)">{{ uiText('editor.cancel') }}</UiButton>
          <UiButton type="submit" :aria-haspopup="accessChanges.length ? 'dialog' : undefined" :icon="editing ? 'save' : 'send'" :loading="saving">{{ uiText(editing ? 'employer.ui.save-membership' : 'employer.team.createInvitation') }}</UiButton>
        </UiRegion>
      </UiForm>
    </UiRegion>
    <UiRegion as="section" v-if="invitationCode" :class="panel" class="mt-5 space-y-3">
      <UiText inherit class="text-sm text-secondary">{{ uiText('employer.team.invitationShareHint') }}</UiText>
      <FormField icon="link" :label="uiText('employer.team.invitationLink')" readonly>
        <FormInput :model-value="invitationLink" type="url" />
      </FormField>
      <FormField icon="password" :label="uiText('employer.team.invitationCode')" readonly>
        <FormInput :model-value="invitationCode" :spellcheck="false" />
      </FormField>
      <UiButton icon="copy" v-if="clipboardAvailable" variant="secondary" @click="copyInvitation">{{ uiText('employer.team.copyInvitation') }}</UiButton>
    </UiRegion>
    <TeamActivityPanels v-if="data" :key="String(route.query.company_id ?? '')" class="mt-5" :revision="revision" />
  </WorkspaceStatus>
  <UiModal editor-icon="team" scrollable :open="Boolean(selectedAssignment)" :title="uiText('employer.team.assignments')" @close="selectedAssignment = null">
    <WorkspaceStatus :loading="assignment.loading.value" :error="assignment.error.value" :error-state="assignment.errorState.value" @retry="assignment.load">
      <UiText inherit v-if="!assignment.data.value?.length" class="text-secondary">{{ uiText('candidate.ui.no-candidates-found') }}</UiText>
      <UiRecordList v-else class="space-y-3" :item-key="row => row.application_id" :items="assignment.data.value ?? []" v-slot="{ item }">
        <UiLink purpose="record" class="inline-flex items-center gap-2 text-info underline" :to="{ name: 'employer.applications.show', params: { id: item.application_id }, query: params }">
          <UiAvatar :name="item.candidate_name" :src="item.candidate_avatar_url" :size="24" decorative />
          <UiText as="span" inherit class="min-w-0 wrap-anywhere">{{ item.candidate_name }} · {{ item.job_title }}</UiText>
        </UiLink>
      </UiRecordList>
      <UiPagination class="mt-4" :page="assignment.meta.value.current_page ?? assignmentPage" :last-page="assignment.meta.value.last_page" size="md" compact @update:page="assignmentPage = $event" />
    </WorkspaceStatus>
  </UiModal>
  <UiConfirmDialog v-bind="confirmation" />
  <UiConfirmDialog :open="Boolean(selectedTransfer)" confirm-icon="team" :title="uiText('employer.team.transfer')"
    :description="[company?.name, uiText('employer.team.transferConfirm', undefined, { name: selectedTransfer?.user.name ?? '' })].filter(Boolean).join(' · ')" :loading="saving"
    :confirm-label="uiText('employer.team.transfer')" :cancel-label="uiText('editor.cancel')" :close-on-confirm="false"
    @update:open="!$event && (selectedTransfer = null)" @confirm="transfer" :error="problem" />
</template>
