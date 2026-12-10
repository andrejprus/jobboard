<script setup>
import { CompanyPermission, TeamMemberRole } from '@/generated/enums';
import FormError from '@/components/forms/FormError.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormMultiSelect from '@/components/forms/FormMultiSelect.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import { useFieldValidation } from '@/components/forms/validationErrors';
import { inviteCompanyMember, loadTeamDepartments, transferCompanyOwnership, updateCompanyMember } from '@/modules/companies/api';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { computed, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import UiButton from '@/components/ui/UiButton.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import TeamActivityPanels from '../components/TeamActivityPanels.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import OperationNotice from '../../../components/feedback/OperationNotice.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import WorkspaceStatus from '../../../components/feedback/WorkspaceStatus.vue';
import { field, humanize, panel, primaryButton, secondaryButton, useOperation, useWorkspaceData } from '../../../composables/employerWorkspace';

const page = ref(1);
const { data, meta, response, loading, error, load, params } = useWorkspaceData('/team', { filters: () => ({ page: page.value }) });
const { data: jobs, hasNext: moreJobs, loadNext: loadJobs } = useWorkspaceData('/jobs', { filters: () => ({ per_page: 50 }) });
const { saving, notice, problem, errors, submit } = useOperation();
const validation = useFieldValidation(errors);
const router = useRouter();
const route = useRoute();
const auth = useAuthStore();
const clipboardAvailable = typeof navigator.clipboard?.writeText === 'function';
const { text: uiText } = useLanguageStore();
const editing = ref(null);
const invitationCode = ref('');
const invitationLink = new URL(router.resolve({ name: 'company-invitation' }).href, window.location.origin).href;
const revision = ref(0);
const selectedTransfer = ref(null);
const selectedAssignment = ref(null);
const assignmentPage = ref(1);
const assignment = useWorkspaceData(() => selectedAssignment.value ? `/team/${selectedAssignment.value.id}/assignments` : null, {
    filters: () => ({ page: assignmentPage.value }),
});
const departments = ref([]);
const departmentPage = ref(1);
const nextDepartmentPage = ref(null);
const loadingDepartments = ref(false);
const form = reactive({ email: '', role: TeamMemberRole.Recruiter, position: '', department_id: null, job_ids: [], permissions: [], active: true });
const roleOptions = computed(() => Object.values(TeamMemberRole)
    .filter((value) => response.value?.roles?.includes(value))
    .map((value) => ({ value, label: humanize(value) })));
const permissionOptions = computed(() => Object.values(CompanyPermission)
    .filter((value) => response.value?.permissions?.includes(value))
    .map((value) => ({ value, label: value.replace('.', ' · ') })));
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
        ? { email: member.user.email, role: member.role, position: member.position, department_id: member.department_id,
            job_ids: member.jobs.map((job) => job.id), permissions: [...member.permissions], active: member.active }
        : { email: '', role: TeamMemberRole.Recruiter, position: '', department_id: null, job_ids: [], permissions: [], active: true });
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

function save() {
    const editingId = editing.value;
    const selection = params.value;
    submit(async () => {
        const { email, ...values } = form;
        if (editingId) {
            await updateCompanyMember(editingId, values, { params: selection });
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
  <WorkspaceStatus :loading="loading" :error="error" @retry="load">
    <div v-if="data" class="grid items-start gap-5 xl:layout-main-side">
      <section :class="panel" aria-labelledby="team-members">
        <h2 id="team-members" class="mb-3 font-semibold">{{ uiText('employer.ui.members') }}</h2>
        <p v-if="response.owner" class="mb-2 rounded-lg bg-canvas px-3 py-2 text-sm"><strong>{{ response.owner.user.name }}</strong> {{ uiText('employer.ui.company-owner') }}</p>
        <ul class="divide-y divide-subtle">
          <li v-for="member in data" :key="member.id" class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
            <div>
              <p class="font-semibold">{{ member.user.name }} <span v-if="!member.active" class="ml-1 font-normal text-secondary">{{ uiText('employer.ui.inactive-2') }}</span></p>
              <p class="text-secondary">{{ humanize(member.role) }}{{ member.position ? ` · ${member.position}` : '' }}</p>
              <p v-if="member.department_name" class="text-secondary">{{ member.department_name }}</p>
              <p v-if="member.jobs.length" class="wrap-anywhere text-muted">{{ member.jobs.map((job) => job.title).join(', ') }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
              <UiButton v-if="member.assigned_candidates_count" variant="secondary" @click="openAssignments(member)">
                {{ uiText('employer.team.assignments') }} ({{ member.assigned_candidates_count }})
              </UiButton>
              <button v-if="member.user_id !== auth.user?.id && (response.can_transfer || member.role !== TeamMemberRole.CompanyAdministrator)"
                type="button" :class="secondaryButton" @click="edit(member)">{{ uiText('employer.ui.edit-access') }}</button>
              <UiButton v-if="response.can_transfer && member.active && member.role === TeamMemberRole.CompanyAdministrator" variant="secondary"
                @click="selectedTransfer = member">{{ uiText('employer.team.transfer') }}</UiButton>
            </div>
          </li>
        </ul>
        <UiPagination class="mt-4" :page="meta.current_page ?? page" :last-page="meta.last_page" size="md" compact @update:page="page = $event" />
      </section>

      <form :class="panel" class="space-y-4" @submit.prevent="save">
        <h2 class="font-semibold">{{ editing ? uiText('employer.ui.edit-membership') : uiText('employer.team.invite') }}</h2>
        <label class="block space-y-1 text-sm"><span>{{ uiText('employer.ui.employer-email') }}</span><input v-model="form.email" v-bind="validation.attrs('email')" type="email" required :disabled="Boolean(editing)" :class="field"></label>
        <FormError :id="validation.id('email')" :messages="validation.messages('email')" />
        <label class="block space-y-1 text-sm">
          <span>{{ uiText('common.ui.role') }}</span>
          <FormSelect v-model="form.role" v-bind="validation.attrs('role')" :options="roleOptions" required />
        </label>
        <FormError :id="validation.id('role')" :messages="validation.messages('role')" />
        <label class="block space-y-1 text-sm"><span>{{ uiText('employer.ui.position') }}</span><input v-model="form.position" v-bind="validation.attrs('position')" type="text" maxlength="150" :class="field"></label>
        <FormError :id="validation.id('position')" :messages="validation.messages('position')" />
        <label class="block space-y-1 text-sm">
          <span>{{ uiText('employer.team.department') }}</span>
          <select v-model="form.department_id" v-bind="validation.attrs('department_id')" :class="field">
            <option :value="null">{{ uiText('employer.team.noDepartment') }}</option>
            <option v-for="department in availableDepartments" :key="department.id" :value="department.id">{{ department.name }}</option>
          </select>
        </label>
        <FormError :id="validation.id('department_id')" :messages="validation.messages('department_id')" />
        <UiButton v-if="!departments.length || nextDepartmentPage" variant="secondary" :disabled="loadingDepartments"
          @click="loadDepartments">{{ uiText('employer.team.loadDepartments') }}</UiButton>
        <label class="block space-y-1 text-sm">
          <span>{{ uiText('employer.ui.assigned-vacancies') }}</span>
          <select v-model="form.job_ids" v-bind="validation.attrs('job_ids')" multiple :class="field" size="4">
            <option v-for="job in jobs ?? []" :key="job.id" :value="job.id">{{ job.title }}</option>
            <option v-for="job in (data.find((item) => item.id === editing)?.jobs ?? []).filter((item) => !jobs?.some((job) => job.id === item.id))" :key="job.id" :value="job.id">{{ job.title }}</option>
          </select>
        </label>
        <FormError :id="validation.id('job_ids')" :messages="validation.messages('job_ids')" />
        <UiButton v-if="moreJobs" variant="secondary" @click="loadJobs">{{ uiText('employer.team.moreJobs') }}</UiButton>
        <label class="block space-y-1 text-sm">
          <span>{{ uiText('employer.ui.additional-permissions') }}</span>
          <FormMultiSelect v-model="form.permissions" v-bind="validation.attrs('permissions')" :options="permissionOptions" :size="4" />
        </label>
        <FormError :id="validation.id('permissions')" :messages="validation.messages('permissions')" />
        <label v-if="editing" class="flex items-center gap-2 text-sm"><input v-model="form.active" v-bind="validation.attrs('active')" type="checkbox"> {{ uiText('employer.ui.active-membership') }}</label>
        <FormError :id="validation.id('active')" :messages="validation.messages('active')" />
        <OperationNotice :notice="notice" :problem="problem" />
        <div class="flex gap-2">
          <button type="submit" :class="primaryButton" :disabled="saving">{{ uiText(editing ? 'employer.ui.save-membership' : 'employer.team.createInvitation') }}</button>
          <button v-if="editing" type="button" :class="secondaryButton" @click="edit(null)">{{ uiText('editor.cancel') }}</button>
        </div>
      </form>
    </div>
    <section v-if="invitationCode" :class="panel" class="mt-5 space-y-3">
      <p class="text-sm text-secondary">{{ uiText('employer.team.invitationShareHint') }}</p>
      <FormField :label="uiText('employer.team.invitationLink')" readonly>
        <FormInput :model-value="invitationLink" type="url" />
      </FormField>
      <FormField :label="uiText('employer.team.invitationCode')" readonly>
        <FormInput :model-value="invitationCode" :spellcheck="false" />
      </FormField>
      <UiButton v-if="clipboardAvailable" variant="secondary" @click="copyInvitation">{{ uiText('employer.team.copyInvitation') }}</UiButton>
    </section>
    <TeamActivityPanels v-if="data" :key="String(route.query.company_id ?? '')" class="mt-5" :revision="revision" />
  </WorkspaceStatus>
  <UiModal :open="Boolean(selectedAssignment)" :title="uiText('employer.team.assignments')" @close="selectedAssignment = null">
    <WorkspaceStatus :loading="assignment.loading.value" :error="assignment.error.value" @retry="assignment.load">
      <p v-if="!assignment.data.value?.length" class="text-secondary">{{ uiText('candidate.ui.no-candidates-found') }}</p>
      <ul v-else class="space-y-3">
        <li v-for="item in assignment.data.value ?? []" :key="item.application_id">
          <RouterLink class="wrap-anywhere text-info underline" :to="{ name: 'employer.applications.show', params: { id: item.application_id }, query: params }">
            {{ item.candidate_name }} · {{ item.job_title }}
          </RouterLink>
        </li>
      </ul>
      <UiPagination class="mt-4" :page="assignment.meta.value.current_page ?? assignmentPage" :last-page="assignment.meta.value.last_page" size="md" compact @update:page="assignmentPage = $event" />
    </WorkspaceStatus>
  </UiModal>
  <UiConfirmDialog :open="Boolean(selectedTransfer)" :title="uiText('employer.team.transfer')"
    :description="uiText('employer.team.transferConfirm', undefined, { name: selectedTransfer?.user.name ?? '' })" :loading="saving"
    :confirm-label="uiText('employer.team.transfer')" :cancel-label="uiText('editor.cancel')" :close-on-confirm="false"
    @update:open="!$event && (selectedTransfer = null)" @confirm="transfer">
    <OperationNotice v-if="problem" :notice="''" :problem="problem" />
  </UiConfirmDialog>
</template>
