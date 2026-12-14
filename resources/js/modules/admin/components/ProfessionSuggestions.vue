<script setup lang="ts">
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';
import { computed, onScopeDispose, reactive, ref, shallowRef, watch } from 'vue';
import { FormField, FormRadioGroup, FormSelect, FormTextarea } from '@/components/forms';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiForm from '@/components/forms/UiForm.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import FormReferenceLookup from '@/components/forms/FormReferenceLookup.vue';
import { useFieldValidation, validationErrors } from '@/components/forms/validationErrors';
import { errorMessage } from '@/localization/apiErrors';
import { formatDate } from '@/localization/format';
import { listProfessionSuggestions, reviewProfessionSuggestion } from '@/modules/jobs/api/professionSuggestions';
import { useLanguageStore } from '@/stores/language';
import type { ProfessionReviewInput, ProfessionSuggestionPage } from '@/types/openapi.generated';

const emit = defineEmits<{ reviewed: [] }>();
const language = useLanguageStore();
const { text: t } = language;
const open = ref(false);
const filter = ref('pending');
const page = ref(1);
const result = shallowRef<ProfessionSuggestionPage>();
const loading = ref(false);
const refresh = ref(0);
const readError = shallowRef<unknown>();
const writeError = shallowRef<unknown>();
const saving = ref(false);
const saved = ref(false);
const current = ref<number>();
const errors = ref<Record<string, string[]>>({});
const validation = useFieldValidation(errors);
const form = reactive({ action: '', profession: '', note: '' });
const submission = new AbortController();
onScopeDispose(() => submission.abort());

const statuses = computed(() => [
    { value: 'pending', label: t('admin.references.professionSuggestions.pending') },
    { value: 'approved', label: t('admin.references.professionSuggestions.approved') },
    { value: 'rejected', label: t('admin.references.professionSuggestions.rejected') },
]);
const actions = computed(() => [
    { value: 'create', icon: 'add', label: t('admin.references.professionSuggestions.create') },
    { value: 'link', icon: 'link', label: t('admin.references.professionSuggestions.link') },
    { value: 'reject', icon: 'reject', label: t('admin.references.professionSuggestions.reject') },
]);
const decision = computed<ProfessionReviewInput>(() => ({
    status: !form.action ? '' : form.action === 'reject' ? 'rejected' : 'approved',
    profession_id: form.action === 'link' && form.profession ? Number(form.profession) : null,
    review_note: form.note.trim() || null,
}));

function review(id?: number) {
    current.value = id;
    errors.value = {};
    writeError.value = null;
    saved.value = false;
    Object.assign(form, { action: '', profession: '', note: '' });
}

watch(filter, () => { page.value = 1; });
watch([filter, page], () => { review(); result.value = undefined; });
watch([open, filter, page, () => language.current, refresh], async ([enabled, status, number], _, onCleanup) => {
    if (!enabled) return;
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    loading.value = true;
    readError.value = null;
    try {
        const response = await listProfessionSuggestions(status, number, controller.signal);
        if (controller.signal.aborted) return;
        if (number > response.meta.last_page) {
            page.value = response.meta.last_page;
            return;
        }
        result.value = response;
        if (current.value && !response.data.some(({ id }) => id === current.value)) review();
    } catch (reason) {
        if (controller.signal.aborted) return;
        result.value = undefined;
        readError.value = reason;
    } finally {
        if (!controller.signal.aborted) loading.value = false;
    }
}, { flush: 'post' });

watch(() => form.action, () => {
    errors.value = {};
    writeError.value = null;
    if (form.action !== 'link') form.profession = '';
});

async function submit() {
    if (!current.value || saving.value || !form.action || (form.action === 'link' && !form.profession)) return;
    saving.value = true;
    writeError.value = null;
    errors.value = {};
    try {
        await reviewProfessionSuggestion(current.value, decision.value, submission.signal);
        if (submission.signal.aborted) return;
        review();
        saved.value = true;
        refresh.value++;
        emit('reviewed');
    } catch (reason) {
        if (submission.signal.aborted) return;
        errors.value = validationErrors(reason);
        if (!Object.keys(errors.value).length) writeError.value = reason;
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <UiCard variant="surface" class="grid min-w-0 gap-4 p-4" data-test="profession-suggestions">
        <div>
            <UiButton icon="history" type="button" variant="secondary" :aria-expanded="open" :disabled="saving" @click="open = !open">
                {{ t('admin.references.professionSuggestions.title') }}
            </UiButton>
        </div>
        <template v-if="open">
            <UiForm validation-route="audience.admin.profession-suggestions.index" :validation-values="{ status: filter }"
                class="flex flex-wrap items-end gap-3" @submit="refresh++">
                <FormField id="suggestion-status" name="status" icon="filters" :label="t('common.ui.status')" :disabled="saving">
                    <FormSelect v-model="filter" :options="statuses" :clearable="false" />
                </FormField>
                <UiButton icon="refresh" type="submit" variant="secondary" :disabled="saving" :loading="loading">{{ t('components.states.refresh') }}</UiButton>
            </UiForm>
            <p v-if="saved" role="status" class="text-sm text-success">{{ t('admin.references.professionSuggestions.saved') }}</p>
            <p v-if="readError" role="alert" class="text-sm text-danger">{{ errorMessage(readError) }}</p>
            <UiLoadingState v-else-if="loading && !result" layout="list" :label="t('common.ui.loading')" />
            <p v-else-if="!result?.data.length" role="status" class="text-sm text-muted">{{ t('admin.references.professionSuggestions.empty') }}</p>
            <article v-for="row in result?.data" :key="row.id" class="grid min-w-0 gap-3 wrap-anywhere border-t border-subtle pt-4">
                <div>
                    <UiHeading as="h3" class="text-strong" :lang="row.locale">{{ row.profession_name }}</UiHeading>
                    <p class="mt-1 text-sm text-secondary">{{ [row.category_label, row.subcategory_label].filter(Boolean).join(' · ') || t('common.reference.unavailable') }}</p>
                    <p class="text-sm text-muted">
                        <UiFlagLabel :locale="row.locale" :label="row.locale" /> · {{ t('navigation.employer.section.company') }} #{{ row.company_id }}
                        · {{ formatDate(row.created_at, { dateStyle: 'medium' }, language.current) }}
                    </p>
                </div>
                <dl class="ui-editor-grid text-sm">
                    <UiDescriptionItem icon="document" :label="t('candidate.profile.description')" term-class="font-semibold">
                        <span :lang="row.locale" class="whitespace-pre-line">{{ row.description }}</span>
                    </UiDescriptionItem>
                    <UiDescriptionItem icon="help" :label="t('jobForm.professionSuggestion.justification')" term-class="font-semibold">
                        <span :lang="row.locale" class="whitespace-pre-line">{{ row.justification }}</span>
                    </UiDescriptionItem>
                    <UiDescriptionItem v-if="row.alternative_names.length" icon="jobs" :label="t('jobForm.professionSuggestion.aliases')" term-class="font-semibold">
                        <span :lang="row.locale">{{ row.alternative_names.join(', ') }}</span>
                    </UiDescriptionItem>
                    <UiDescriptionItem v-if="row.suggested_skills.length" icon="skills" :label="t('jobForm.professionSuggestion.skills')" term-class="font-semibold">
                        <span :lang="row.locale">{{ row.suggested_skills.join(', ') }}</span>
                    </UiDescriptionItem>
                    <UiDescriptionItem v-if="row.possible_duplicates.length" icon="comparison" class="ui-editor-wide"
                        :label="t('jobForm.professionSuggestion.duplicates')" term-class="font-semibold">
                        <ul>
                            <li v-for="match in row.possible_duplicates" :key="match.id">{{ match.name }}</li>
                        </ul>
                    </UiDescriptionItem>
                    <UiDescriptionItem v-if="row.review_note" icon="document" :label="t('admin.references.professionSuggestions.note')" term-class="font-semibold">
                        {{ row.review_note }}
                    </UiDescriptionItem>
                </dl>
                <div v-if="row.status === 'pending' && current !== row.id">
                    <UiButton type="button" icon="verification" variant="secondary" :disabled="saving || loading || !!current" @click="review(row.id)">
                        {{ t('admin.references.professionSuggestions.decision') }}
                    </UiButton>
                </div>
                <UiForm v-if="current === row.id" validation-route="audience.admin.profession-suggestions.update"
                    :validation-route-params="{ suggestion: row.id }" :validation-values="decision" class="ui-editor-form" @submit="submit">
                    <FormErrorSummary :errors="errors" focus-on-error />
                    <FormField name="status" id="suggestion-decision" icon="verification" :disabled="saving" required :error="validation.messages('status')">
                        <FormRadioGroup v-model="form.action" icon="verification" :options="actions" :label="t('admin.references.professionSuggestions.decision')" />
                    </FormField>
                    <FormField v-if="form.action === 'link'" name="profession_id" id="suggestion-existing" icon="jobs" required
                        :label="t('candidate.search.profession')" :error="validation.messages('profession_id')" :disabled="saving">
                        <FormReferenceLookup :model-value="form.profession" kind="professions" :parent-id="row.subcategory_id"
                            @update:model-value="form.profession = typeof $event === 'string' ? $event : ''" />
                    </FormField>
                    <FormField name="review_note" id="suggestion-note" icon="document" :required="form.action === 'reject'"
                        :label="t('admin.references.professionSuggestions.note')" :error="validation.messages('review_note')" :disabled="saving">
                        <FormTextarea v-model="form.note" maxlength="1500" :rows="3" />
                    </FormField>
                    <p v-if="writeError" role="alert" class="text-sm text-danger">{{ errorMessage(writeError) }}</p>
                    <UiRegion class="ui-editor-actions">
                        <UiButton icon="save" type="submit" :loading="saving" :disabled="loading">{{ t('admin.references.professionSuggestions.save') }}</UiButton>
                        <UiButton icon="close" type="button" variant="secondary" :disabled="saving" @click="review()">{{ t('editor.cancel') }}</UiButton>
                    </UiRegion>
                </UiForm>
            </article>
            <UiPagination v-if="result" v-model:page="page" :disabled="saving || loading" :last-page="result.meta.last_page"
                :label="t('admin.references.professionSuggestions.title')" />
        </template>
    </UiCard>
</template>
