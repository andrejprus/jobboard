<script setup>
import { ApplicationStatus } from '@/generated/enums';
import { validationErrors } from '@/components/forms/validationErrors';
import { addApplicationNote, assignApplication, markApplicationViewed, moveApplication } from '@/modules/applications/api';
import { formatScreeningAnswer } from '@/modules/applications/schemas/screening';
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import { useReferenceOptions } from '@/components/forms/formCatalog';
import PageHeader from '@/components/layouts/PageHeader.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';
import OfferPanel from '@/components/applications/OfferPanel.vue';
import OperationNotice from '../../../components/feedback/OperationNotice.vue';
import ScorecardPanel from '../../recruitment/components/ScorecardPanel.vue';
import WorkspaceStatus from '../../../components/feedback/WorkspaceStatus.vue';
import { endpoint, field, formatDate, humanize, panel, primaryButton, secondaryButton, useOperation, useWorkspaceData } from '../../../composables/employerWorkspace';

const FormRichTextEditor = defineAsyncComponent(() => import('@/components/forms/FormRichTextEditor.vue'));

const route = useRoute();
const language = useLanguageStore();
const { text: t } = language;
const id = computed(() => route.params.id);
const { data, loading, error, load, params, scoped } = useWorkspaceData(() => `/applications/${id.value}`);
const { data: stages } = useWorkspaceData('/pipeline/stages');
const { data: recruiters, hasNext: moreRecruiters, loadNext: loadRecruiters, loading: recruitersBusy, error: recruiterError } = useWorkspaceData(() => data.value?.job ? '/team/eligible' : null, { filters: () => ({ job_id: data.value?.job.id }) });
const { saving, notice, problem, errors, submit } = useOperation();
const note = ref('');
const noteErrors = ref([]);
const stage = ref('');
const assignee = ref(null);
const closingReason = ref('');
const reasonCode = ref(null);
const viewed = ref(null);
const selectedStage = computed(() => stages.value?.find((item) => item.key === stage.value));
const closingStage = computed(() => [ApplicationStatus.Closed, ApplicationStatus.Rejected].includes(selectedStage.value?.public_status));
const reasons = useReferenceOptions(() => closingStage.value ? 'rejection_reasons' : null, { locale: () => language.current, valueKey: 'code' });
const reasonOptions = computed(() => reasons.options.value.map(({ value, label }) => ({ value, label })));
const reasonName = (code, fallback) => reasonOptions.value.find(({ value }) => value === code)?.label ?? fallback;
watch([() => route.query.panel, () => data.value?.can_view_offers], ([selectedPanel, available]) => {
    if (selectedPanel !== 'offers' || !available) return;
    const panel = document.getElementById('job-offers');
    panel?.scrollIntoView?.({ block: 'center' });
    panel?.focus({ preventScroll: true });
}, { flush: 'post' });
watch(id, () => {
    note.value = '';
    noteErrors.value = [];
    closingReason.value = '';
    reasonCode.value = null;
});
watch(data, (application) => {
    if (!application) return;
    assignee.value = application.assigned_to;
    stage.value = application.stage_key ?? '';
    closingReason.value = '';
    reasonCode.value = null;
    if (application.can_manage && application.status === ApplicationStatus.Pending && viewed.value !== application.id) {
        viewed.value = application.id;
        submit(() => markApplicationViewed(application.id, {}, { params: params.value }));
    }
});

function move() {
    submit(async () => {
        const payload = { stage_key: stage.value, closing_reason: closingStage.value ? closingReason.value || null : null };
        if (closingStage.value && reasonCode.value) payload.closing_reason_code = reasonCode.value;
        await moveApplication(id.value, payload, { params: params.value });
        await load();
    }, t('employer.ui.hiring-stage-updated'));
}

function assign() {
    submit(async () => {
        await assignApplication(id.value, { assigned_to: assignee.value }, { params: params.value });
        await load();
    }, t('employer.ui.recruiter-assignment-saved'));
}

function addNote() {
    submit(async () => {
        noteErrors.value = [];
        try {
            await addApplicationNote(id.value, { body_document: note.value }, { params: params.value });
        } catch (issue) {
            const errors = validationErrors(issue);
            noteErrors.value = errors?.body_document ?? errors?.body ?? [];
            throw issue;
        }
        note.value = '';
        await load();
    }, t('employer.ui.internal-note-added'));
}
</script>

<template>
  <PageHeader :title="data?.candidate.name ?? t('common.ui.application-details')" :description="data ? `${data.job.title} · ${humanize(data.status)}` : ''">
    <template v-if="data" #actions>
      <RouterLink :to="scoped('/employer/candidates')" :class="secondaryButton">{{ t('employer.ui.all-applicants') }}</RouterLink>
      <a v-if="data.has_resume" :href="endpoint(`/applications/${id}/resume`, params)" :class="secondaryButton">{{ t('employer.ui.download-submitted-cv') }}</a>
      <RouterLink :to="scoped('/employer/calendar', { application_id: id })" :class="primaryButton">{{ t('navigation.candidate.interviews') }}</RouterLink>
    </template>
  </PageHeader>

  <WorkspaceStatus :loading="loading" :error="error" @retry="load">
    <div v-if="data" class="space-y-5">
      <OperationNotice :notice="notice" :problem="problem" />
      <div class="grid items-start gap-5 xl:grid-cols-2">
        <div class="space-y-5">
          <section :class="panel">
            <h2 class="font-semibold">{{ t('common.ui.application') }}</h2>
            <p class="mt-1 text-sm text-secondary">{{ t('employer.ui.received-value1', undefined, { value1: (formatDate(data.created_at)) }) }}</p>
            <RichTextContent v-if="data.cover_letter_document || data.cover_letter"
                :value="data.cover_letter_document ?? data.cover_letter" class="mt-4 text-sm text-strong" />
            <dl v-if="data.answers?.length" class="mt-3 space-y-2 text-sm">
              <div v-for="answer in data.answers" :key="answer.id">
                <dt class="font-semibold">{{ answer.question }}</dt>
                <dd class="whitespace-pre-line text-secondary">{{ formatScreeningAnswer(answer.answer, t) }}</dd>
              </div>
            </dl>
            <RouterLink :to="scoped(`/employer/candidates/${data.candidate.id}`)" class="mt-4 inline-block text-sm font-semibold text-info">{{ t('employer.ui.professional-profile') }}</RouterLink>
          </section>

          <section v-if="data.can_manage && data.status !== ApplicationStatus.Withdrawn" :class="panel" class="space-y-5">
            <form class="space-y-2" @submit.prevent="move">
              <h2 class="font-semibold">{{ t('employer.ui.hiring-stage') }}</h2>
              <label class="block space-y-1 text-sm">
                <span>{{ t('employer.ui.stage') }}</span>
                <select v-model="stage" required :class="field">
                  <option value="">{{ t('employer.ui.select-stage') }}</option><option v-for="item in stages ?? []" :key="item.key" :value="item.key">{{ item.name }}</option>
                </select>
              </label>
              <template v-if="closingStage">
                <FormField id="rejection-reason" :label="t('employer.rejection.catalogLabel')" :error="errors.closing_reason_code" :loading="reasons.loading.value">
                  <FormSelect v-model="reasonCode" :options="reasonOptions" :placeholder="t('employer.rejection.optional')" :empty-value="null" />
                </FormField>
                <p v-if="reasons.error.value" role="alert" class="text-sm text-danger">
                  {{ t('common.reference.unavailable') }}
                  <button type="button" class="underline" @click="reasons.reload">{{ t('common.retry') }}</button>
                </p>
                <label class="block space-y-1 text-sm">
                  <span>{{ t('employer.ui.internal-closing-reason') }}</span><textarea v-model="closingReason" rows="2" maxlength="2000" :class="field" />
                </label>
              </template>
              <button type="submit" :class="secondaryButton" :disabled="saving || !stage">{{ t('employer.ui.update-stage') }}</button>
            </form>

            <form class="space-y-2" @submit.prevent="assign">
              <label class="block space-y-1 text-sm font-semibold">
                <span>{{ t('common.ui.responsible-recruiter') }}</span>
                <select v-model="assignee" :class="field">
                  <option :value="null">{{ t('employer.ui.unassigned') }}</option>
                  <option v-for="recruiter in recruiters ?? []" :key="recruiter.id" :value="recruiter.id">{{ recruiter.name }}</option>
                </select>
              </label>
              <button v-if="moreRecruiters" type="button" :class="secondaryButton" :disabled="recruitersBusy" @click="loadRecruiters">
                {{ t('jobs.search.next') }}
              </button>
              <p v-if="recruiterError && recruiters?.length" class="text-sm text-danger" role="alert">{{ recruiterError }}</p>
              <button type="submit" :class="secondaryButton" :disabled="saving">{{ t('employer.ui.assign-recruiter') }}</button>
            </form>
          </section>

          <section :class="panel">
            <h2 class="font-semibold">{{ t('employer.ui.stage-history') }}</h2>
            <ul v-if="data.history?.length" class="mt-2 divide-y divide-subtle">
              <li v-for="step in data.history" :key="step.id" class="py-2 text-sm text-secondary">
                {{ humanize(step.from_stage) }}
                <UiIcon name="forward" :label="t('common.ui.transition-to')" />
                {{ humanize(step.to_stage) }}
                <span v-if="step.public_status"> · {{ humanize(step.public_status) }}</span>
                <span v-if="step.closing_reason_code"> · {{ reasonName(step.closing_reason_code, step.closing_reason_name) }}</span>
                <span class="block text-xs text-muted">{{ formatDate(step.created_at) }}</span>
              </li>
            </ul>
            <p v-else class="mt-2 text-sm text-secondary">{{ t('employer.ui.no-recorded-changes') }}</p>
          </section>
        </div>

        <div class="space-y-5">
          <OfferPanel v-if="data.can_view_offers" id="job-offers" tabindex="-1" :application-id="id" @stage-changed="load" />
          <section v-if="data.can_write_notes || data.notes.length" :class="panel">
            <h2 class="font-semibold">{{ t('employer.ui.internal-notes') }}</h2>
            <ul v-if="data.notes.length" class="my-3 divide-y divide-subtle">
              <li v-for="entry in data.notes" :key="entry.id" class="py-2 text-sm">
                <RichTextContent :value="entry.body_document ?? entry.body" />
                <p class="text-xs text-muted">{{ formatDate(entry.created_at) }}</p>
              </li>
            </ul>
            <form v-if="data.can_write_notes" class="mt-3 space-y-2" @submit.prevent="addNote">
              <FormField :label="t('editor.applicationNote')" :error="noteErrors" :disabled="saving" required>
                <FormRichTextEditor v-model="note" format="json" />
              </FormField>
              <button type="submit" :class="secondaryButton" :disabled="saving">{{ t('employer.ui.add-note') }}</button>
            </form>
          </section>
          <ScorecardPanel v-if="data.can_score" :application-id="id" />
        </div>
      </div>
    </div>
  </WorkspaceStatus>
</template>
