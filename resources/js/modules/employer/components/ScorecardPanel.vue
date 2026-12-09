<script setup>
import { computed, reactive, ref, watch } from 'vue';
import OperationNotice from './OperationNotice.vue';
import WorkspaceStatus from './WorkspaceStatus.vue';
import { employerApi } from '../api';
import api from '@/services/api';
import { field, formatDate, panel, primaryButton, secondaryButton, useOperation, useWorkspaceData } from '../workspace';

const props = defineProps({ applicationId: { type: [Number, String], required: true } });
const { data: scores, loading, error, load, params } = useWorkspaceData(() => `/applications/${props.applicationId}/scorecards`);
const { data: templates, response, load: loadTemplates } = useWorkspaceData('/scorecards/templates');
const { saving, notice, problem, submit } = useOperation();
const templateId = ref(null);
const template = computed(() => templates.value?.find((item) => item.id === templateId.value));
const ratings = ref([]);
const creating = ref(false);
const draft = reactive({ name: '', criteria: '', category_id: null });
const categories = ref([]);

watch(template, (value) => {
    ratings.value = (value?.criteria ?? []).map((criterion) => ({ criterion, score: 3, comment: '' }));
});

function save() {
    submit(async () => {
        await employerApi.put(`/applications/${props.applicationId}/scorecards`, { template_id: templateId.value, ratings: ratings.value }, { params: params.value });
        await load();
    }, 'Your assessment was saved.');
}

async function toggleTemplateForm() {
    creating.value = !creating.value;
    if (creating.value && !categories.value.length) {
        try {
            const response = await api.get('/v1/public/categories');
            categories.value = response.data.data ?? response.data;
        } catch {
            categories.value = [];
        }
    }
}

function addTemplate() {
    submit(async () => {
        const criteria = draft.criteria.split(/\r?\n/).map((text) => text.trim()).filter(Boolean);
        const result = await employerApi.post('/scorecards/templates', { name: draft.name, criteria, category_id: draft.category_id }, { params: params.value });
        await loadTemplates();
        templateId.value = result.data.id;
        creating.value = false;
        Object.assign(draft, { name: '', criteria: '', category_id: null });
    }, 'Scorecard template added.');
}
</script>

<template>
  <section :class="panel" class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <h2 class="font-semibold">Interview scorecards</h2>
      <button v-if="response?.can_manage" type="button" :class="secondaryButton" @click="toggleTemplateForm">{{ creating ? 'Cancel' : 'Add template' }}</button>
    </div>

    <OperationNotice :notice="notice" :problem="problem" />
    <form v-if="creating" class="space-y-3 rounded-lg bg-gray-50 p-3" @submit.prevent="addTemplate">
      <label class="block space-y-1 text-sm"><span>Template name</span><input v-model="draft.name" maxlength="150" required :class="field"></label>
      <label v-if="categories.length" class="block space-y-1 text-sm"><span>Profession category</span>
        <select v-model="draft.category_id" :class="field">
          <option :value="null">Any category</option>
          <option v-for="category in categories" :key="category.id" :value="category.id">{{ category.name }}</option>
        </select>
      </label>
      <label class="block space-y-1 text-sm"><span>Criteria (one per line)</span><textarea v-model="draft.criteria" rows="4" required :class="field" /></label>
      <button type="submit" :class="primaryButton" :disabled="saving">Save template</button>
    </form>

    <form v-if="templates?.length" class="space-y-3" @submit.prevent="save">
      <label class="block space-y-1 text-sm">
        <span>Assessment template</span>
        <select v-model="templateId" :class="field">
          <option :value="null">Choose a template</option>
          <option v-for="item in templates" :key="item.id" :value="item.id">{{ item.name }}</option>
        </select>
      </label>
      <fieldset v-for="rating in ratings" :key="rating.criterion" class="space-y-2 rounded-lg border border-gray-200 p-3">
        <legend class="px-1 text-sm font-semibold">{{ rating.criterion }}</legend>
        <label class="block space-y-1 text-sm"><span>Score (1 to 5)</span><input v-model.number="rating.score" type="number" min="1" max="5" required :class="field"></label>
        <label class="block space-y-1 text-sm"><span>Comment</span><textarea v-model="rating.comment" rows="2" maxlength="2000" :class="field" /></label>
      </fieldset>
      <button v-if="ratings.length" type="submit" :class="primaryButton" :disabled="saving">Save assessment</button>
    </form>
    <p v-else-if="templates" class="text-sm text-gray-600">No assessment templates have been added.</p>

    <WorkspaceStatus :loading="loading" :error="error" @retry="load">
      <ul v-if="scores?.length" class="divide-y divide-gray-100 border-t border-gray-100">
        <li v-for="score in scores" :key="score.id" class="py-3 text-sm">
          <p class="font-semibold">{{ score.template }} · {{ score.author ?? 'Deleted account' }}</p>
          <p class="text-xs text-gray-500">{{ formatDate(score.created_at) }}</p>
          <dl class="mt-2 space-y-1">
            <div v-for="rating in score.ratings" :key="rating.criterion">
              <dt class="font-medium">{{ rating.criterion }} · {{ rating.score }}/5</dt>
              <dd v-if="rating.comment" class="whitespace-pre-line text-gray-600">{{ rating.comment }}</dd>
            </div>
          </dl>
        </li>
      </ul>
    </WorkspaceStatus>
  </section>
</template>
