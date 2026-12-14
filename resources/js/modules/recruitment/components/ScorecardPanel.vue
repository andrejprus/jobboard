<script setup>
import { RecruitmentDocuments } from '@/modules/media/components/documents';
import * as apiRoutes from '@/generated/apiRoutes';

import UiButton from '@/components/ui/UiButton.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import { useConfirmation } from '@/composables/useConfirmation';
import UiForm from '@/components/forms/UiForm.vue';
import { richTextPlain } from '@/components/forms/richTextContent';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import { FormInput, FormSelect, FormTextarea } from '@/components/forms';
import OccupationPicker from '@/components/forms/OccupationPicker.vue';
import { ScorecardRating } from '@/generated/enums';
import { useFieldValidation, validationErrors } from '@/components/forms/validationErrors';
import { createScorecardTemplate, listScorecardCategories, saveScorecard } from '@/modules/recruitment/api';
import { computed, defineAsyncComponent, reactive, ref, watch } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import FormField from '@/components/forms/FormField.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import OperationNotice from '../../../components/feedback/OperationNotice.vue';
import WorkspaceStatus from '../../../components/feedback/WorkspaceStatus.vue';
import { useLanguageStore } from '@/stores/language';
import { formatDate, panel, primaryButton, secondaryButton, useOperation, useWorkspaceData } from '../../../composables/employerWorkspace';

const FormRichTextEditor = defineAsyncComponent(() => import('@/components/forms/FormRichTextEditor.vue'));

const props = defineProps({ applicationId: { type: [Number, String], required: true } });
const language = useLanguageStore();
const { text: t } = language;
const { data: scores, loading, error, errorState, load, params } = useWorkspaceData(() => apiRoutes.audienceEmployerScorecardsIndex(props.applicationId));
const { data: templates, response, refresh: loadTemplates } = useWorkspaceData(apiRoutes.audienceEmployerScorecardsTemplates());
const { saving, notice, problem, errors, submit } = useOperation();
const validation = useFieldValidation(errors);
const templateId = ref(null);
const template = computed(() => templates.value?.find((item) => item.id === templateId.value));
const ratings = ref([]);
const ratingErrors = ref({});
const creating = ref(false);
const draft = reactive({ name: '', criteria: '', category_id: null });
const { confirmation, ask } = useConfirmation();
const ratingValues = computed(() => JSON.stringify(ratings.value.map(({ score, comment_document }) => [
    score, richTextPlain(comment_document).trim() ? comment_document : null,
])));
const baseline = ref(ratingValues.value);
const ratingsChanged = computed(() => ratingValues.value !== baseline.value);
const dirty = computed(() => ratingsChanged.value || Boolean(draft.name || draft.criteria || draft.category_id));
const confirming = computed(() => confirmation.value.open);
defineExpose({ dirty, saving, confirming });
const editingTemplate = computed(() => creating.value && !!response.value?.can_manage);
const { data: categories, isFetching: categoryLoading, isError: categoryError, refetch: retryCategories } = useQuery({
    queryKey: () => ['scorecard-categories', language.current],
    enabled: editingTemplate,
    queryFn: async ({ signal }) => {
        const { data } = await listScorecardCategories({ signal });
        return (data.data ?? data).map(({ id, name }) => ({ value: id, label: name }));
    },
    retry: false,
    refetchOnWindowFocus: false,
});

// Refreshing the list after template creation must not reset an assessment.
watch(templateId, () => {
    ratings.value = (template.value?.criteria ?? []).map((criterion) => ({ criterion, score: ScorecardRating.Three, comment_document: null }));
    baseline.value = ratingValues.value;
    ratingErrors.value = {};
});

async function chooseTemplate(id) {
    if (saving.value || confirming.value || id === templateId.value) return;
    if (ratingsChanged.value && !await ask(() => ({
        title: t('confirmation.discardTitle'),
        description: [template.value?.name, t('confirmation.discardDescription')].filter(Boolean).join(' · '),
        confirmLabel: t('confirmation.discard'),
        confirmIcon: 'delete',
    }))) return;
    templateId.value = id;
}

function save() {
    submit(async () => {
        ratingErrors.value = {};
        const submitted = ratingValues.value;
        try {
            await saveScorecard(props.applicationId, { template_id: templateId.value, ratings: ratings.value }, { params: params.value });
            baseline.value = submitted;
        } catch (issue) {
            ratingErrors.value = validationErrors(issue);
            throw issue;
        }
        await load();
    }, t('employer.ui.your-assessment-was-saved'));
}

function addTemplate() {
    submit(async () => {
        const criteria = draft.criteria.split(/\r?\n/).map((text) => text.trim()).filter(Boolean);
        const result = await createScorecardTemplate({ name: draft.name, criteria, category_id: draft.category_id }, { params: params.value });
        await loadTemplates();
        if (!ratingsChanged.value) templateId.value = result.data.id;
        creating.value = false;
        Object.assign(draft, { name: '', criteria: '', category_id: null });
    }, t('employer.ui.scorecard-template-added'));
}
</script>

<template>
  <section :class="panel" class="space-y-4">
    <div class="ui-split">
      <UiHeading as="h2" class="font-semibold">{{ t('employer.ui.interview-scorecards') }}</UiHeading>
      <UiButton variant="secondary" v-if="response?.can_manage" type="button" :class="secondaryButton" :disabled="saving" @click="creating = !creating"><UiIcon :name="creating ? 'close' : 'add'" size="inline" /> {{ creating ? t('editor.cancel') : t('employer.ui.add-template') }}</UiButton>
    </div>

    <OperationNotice :notice="notice" :problem="problem" />
    <UiForm validation-route="audience.employer.scorecards.templates.store" :validation-values="draft" v-if="editingTemplate" class="space-y-3 rounded-lg bg-canvas p-3" @submit="addTemplate">
      <FormErrorSummary :errors="validation.pick('name', 'category_id', 'criteria')" focus-on-error />
      <FormField icon="layout" :label="t('employer.ui.template-name')" required name="name" :error="validation.messages('name')" :loading="saving">
        <FormInput v-model="draft.name" maxlength="150" />
      </FormField>
      <FormField icon="category" :label="t('employer.ui.profession-category')" name="category_id" :error="validation.messages('category_id')" :loading="saving || categoryLoading">
        <OccupationPicker category-only :category="draft.category_id" :options="categories ?? []" :disabled="categoryError"
          :placeholder="t('employer.ui.any-category')" @apply="draft.category_id = Number($event.categories[0]) || null" />
        <div v-if="categoryError" role="alert" class="text-danger">
          {{ t('common.reference.unavailable') }}
          <UiButton icon="refresh" type="button" variant="ghost" @click="retryCategories()">{{ t('common.retry') }}</UiButton>
        </div>
      </FormField>
      <FormField :label="t('employer.ui.criteria-one-per-line')" required name="criteria" :error="validation.messages('criteria')" :loading="saving">
        <FormTextarea v-model="draft.criteria" rows="4" />
      </FormField>
      <UiButton type="submit" :class="primaryButton" :disabled="saving"><UiIcon name="save" size="inline" /> {{ t('employer.ui.save-template') }}</UiButton>
    </UiForm>

    <UiForm validation-route="audience.employer.scorecards.save" v-if="templates?.length" class="space-y-3" @submit="save">
      <FormErrorSummary :errors="ratingErrors" focus-on-error />
      <FormField name="template_id" :error="ratingErrors.template_id" :loading="saving" :label="t('employer.ui.assessment-template')">
        <FormSelect :model-value="templateId" :aria-busy="confirming || undefined" @update:model-value="chooseTemplate">
          <template #options>
            <option :value="null">{{ t('employer.ui.choose-a-template') }}</option>
            <option v-for="item in templates" :key="item.id" :value="item.id">{{ item.name }}</option>
          </template>
        </FormSelect>
      </FormField>
      <fieldset v-for="(rating, index) in ratings" :key="rating.criterion" class="space-y-2 rounded-lg border border-subtle p-3">
        <legend class="px-1 text-sm font-semibold"><UiIcon name="filters" class="me-1" decorative /> {{ rating.criterion }}</legend>
        <FormField :label="t('employer.ui.score-1-to-5')" required :name="`ratings.${index}.score`" :error="ratingErrors[`ratings.${index}.score`]" :loading="saving">
          <FormInput v-model.number="rating.score" type="number" :min="ScorecardRating.One" :max="ScorecardRating.Five" />
        </FormField>
        <FormField :name="`ratings.${index}.comment_document`" :label="t('editor.scorecardComment')" :error="ratingErrors[`ratings.${index}.comment_document`]" :disabled="saving">
          <FormRichTextEditor v-model="rating.comment_document" format="json" />
        </FormField>
      </fieldset>
      <UiButton v-if="ratings.length" type="submit" :class="primaryButton" :disabled="saving"><UiIcon name="save" size="inline" /> {{ t('employer.ui.save-assessment') }}</UiButton>
    </UiForm>
    <p v-else-if="templates" class="text-sm text-secondary">{{ t('employer.scorecards.templatesEmpty') }}</p>

    <WorkspaceStatus :loading="loading" :error="error" :error-state="errorState" @retry="load">
      <ul v-if="scores?.length" class="divide-y divide-subtle border-t border-subtle">
        <li v-for="score in scores" :key="score.id" class="py-3 text-sm">
          <p class="flex items-center gap-2 font-semibold">
            <UiAvatar v-if="score.author" :name="score.author" :src="score.author_avatar_url" :size="24" decorative />
            <span class="min-w-0 wrap-anywhere">{{ score.template }} · {{ score.author ?? t('employer.ui.deleted-account') }}</span>
          </p>
          <p class="text-xs text-muted">{{ formatDate(score.created_at) }}</p>
          <dl class="mt-2 space-y-1">
            <div v-for="rating in score.ratings" :key="rating.criterion">
              <dt class="font-medium"><UiIcon name="star" class="me-1" decorative /> {{ rating.criterion }} · {{ rating.score }}/{{ ScorecardRating.Five }}</dt>
              <dd v-if="rating.comment_document || rating.comment" class="text-secondary">
                <RichTextContent :value="rating.comment_document ?? rating.comment" />
              </dd>
            </div>
          </dl>
          <RecruitmentDocuments class="mt-2" subject="scorecard" :owner="score.id" :company-id="params.company_id" />
        </li>
      </ul>
    </WorkspaceStatus>
    <UiConfirmDialog v-bind="confirmation" />
  </section>
</template>
