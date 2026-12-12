<script setup>
import { RecruitmentDocuments } from '@/modules/media/components/documents';
import * as apiRoutes from '@/generated/apiRoutes';

import UiButton from '@/components/ui/UiButton.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import { FormInput, FormSelect, FormTextarea } from '@/components/forms';
import { ScorecardRating } from '@/generated/enums';
import { useFieldValidation, validationErrors } from '@/components/forms/validationErrors';
import { createScorecardTemplate, listScorecardCategories, saveScorecard } from '@/modules/recruitment/api';
import { computed, defineAsyncComponent, reactive, ref, watch } from 'vue';
import FormField from '@/components/forms/FormField.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import OperationNotice from '../../../components/feedback/OperationNotice.vue';
import WorkspaceStatus from '../../../components/feedback/WorkspaceStatus.vue';
import { useLanguageStore } from '@/stores/language';
import { formatDate, panel, primaryButton, secondaryButton, useOperation, useWorkspaceData } from '../../../composables/employerWorkspace';

const FormRichTextEditor = defineAsyncComponent(() => import('@/components/forms/FormRichTextEditor.vue'));

const props = defineProps({ applicationId: { type: [Number, String], required: true } });
const { text: t } = useLanguageStore();
const { data: scores, loading, error, errorState, load, params } = useWorkspaceData(() => apiRoutes.audienceEmployerScorecardsIndex(props.applicationId));
const { data: templates, response, load: loadTemplates } = useWorkspaceData(apiRoutes.audienceEmployerScorecardsTemplates());
const { saving, notice, problem, errors, submit } = useOperation();
const validation = useFieldValidation(errors);
const templateId = ref(null);
const template = computed(() => templates.value?.find((item) => item.id === templateId.value));
const ratings = ref([]);
const ratingErrors = ref({});
const creating = ref(false);
const draft = reactive({ name: '', criteria: '', category_id: null });
const categories = ref([]);

watch(template, (value) => {
    ratings.value = (value?.criteria ?? []).map((criterion) => ({ criterion, score: ScorecardRating.Three, comment_document: null }));
    ratingErrors.value = {};
});

function save() {
    submit(async () => {
        ratingErrors.value = {};
        try {
            await saveScorecard(props.applicationId, { template_id: templateId.value, ratings: ratings.value }, { params: params.value });
        } catch (issue) {
            ratingErrors.value = validationErrors(issue);
            throw issue;
        }
        await load();
    }, t('employer.ui.your-assessment-was-saved'));
}

async function toggleTemplateForm() {
    creating.value = !creating.value;
    if (creating.value && !categories.value.length) {
        try {
            const response = await listScorecardCategories();
            categories.value = response.data.data ?? response.data;
        } catch {
            categories.value = [];
        }
    }
}

function addTemplate() {
    submit(async () => {
        const criteria = draft.criteria.split(/\r?\n/).map((text) => text.trim()).filter(Boolean);
        const result = await createScorecardTemplate({ name: draft.name, criteria, category_id: draft.category_id }, { params: params.value });
        await loadTemplates();
        templateId.value = result.data.id;
        creating.value = false;
        Object.assign(draft, { name: '', criteria: '', category_id: null });
    }, t('employer.ui.scorecard-template-added'));
}
</script>

<template>
  <section :class="panel" class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <UiHeading as="h2" class="font-semibold">{{ t('employer.ui.interview-scorecards') }}</UiHeading>
      <UiButton variant="secondary" v-if="response?.can_manage" type="button" :class="secondaryButton" @click="toggleTemplateForm"><UiIcon :name="creating ? 'close' : 'add'" size="inline" /> {{ creating ? t('editor.cancel') : t('employer.ui.add-template') }}</UiButton>
    </div>

    <OperationNotice :notice="notice" :problem="problem" />
    <UiForm validation-route="audience.employer.scorecards.templates.store" :validation-values="draft" v-if="creating" class="space-y-3 rounded-lg bg-canvas p-3" @submit="addTemplate">
      <FormErrorSummary :errors="validation.pick('name', 'category_id', 'criteria')" focus-on-error />
      <FormField icon="layout" :label="t('employer.ui.template-name')" required name="name" :error="validation.messages('name')" :loading="saving">
        <FormInput v-model="draft.name" maxlength="150" />
      </FormField>
      <FormField icon="jobs" :label="t('employer.ui.profession-category')" v-if="categories.length" name="category_id" :error="validation.messages('category_id')" :loading="saving">
        <FormSelect v-model="draft.category_id">
          <template #options>
            <option :value="null">{{ t('employer.ui.any-category') }}</option>
            <option v-for="category in categories" :key="category.id" :value="category.id">{{ category.name }}</option>
          </template>
        </FormSelect>
      </FormField>
      <FormField :label="t('employer.ui.criteria-one-per-line')" required name="criteria" :error="validation.messages('criteria')" :loading="saving">
        <FormTextarea v-model="draft.criteria" rows="4" />
      </FormField>
      <UiButton type="submit" :class="primaryButton" :disabled="saving"><UiIcon name="save" size="inline" /> {{ t('employer.ui.save-template') }}</UiButton>
    </UiForm>

    <UiForm validation-route="audience.employer.scorecards.save" v-if="templates?.length" class="space-y-3" @submit="save">
      <FormErrorSummary :errors="ratingErrors" focus-on-error />
      <FormField name="template_id" :error="ratingErrors.template_id" :loading="saving" :label="t('employer.ui.assessment-template')">
        <FormSelect v-model="templateId">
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
  </section>
</template>
