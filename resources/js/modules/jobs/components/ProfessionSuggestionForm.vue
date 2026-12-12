<script setup lang="ts">
import { computed, nextTick, onScopeDispose, reactive, ref, shallowRef, watch } from 'vue';
import { FormField, FormInput, FormSelect, FormTextarea } from '@/components/forms';
import UiForm from '@/components/forms/UiForm.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import { useReferenceOptions, type ReferenceEntry } from '@/components/forms/formCatalog';
import { useFieldValidation, validationErrors } from '@/components/forms/validationErrors';
import { searchDebounceMs } from '@/composables/searchDebounce';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import type { ProfessionSuggestion } from '@/types/openapi.generated';
import { lookupSuggestedProfession, submitProfessionSuggestion } from '../api/professionSuggestions';

const props = defineProps<{
    companyId: number;
    categories: ReferenceEntry[];
    categoryId?: number | null;
    subcategoryId?: number | null;
}>();
const language = useLanguageStore();
const { text: t } = language;
const open = ref(false);
let started = false;
const sent = ref('');
const saving = ref(false);
const nameField = ref<{ focus: () => void }>();
const toggle = ref<{ $el: HTMLElement }>();
const failure = shallowRef<unknown>();
const errors = ref<Record<string, string[]>>({});
const validation = useFieldValidation(errors);
const matches = shallowRef<ProfessionSuggestion['possible_duplicates']>([]);
const searching = ref(false);
const lookupFailed = ref(false);
const retry = ref(0);
const submission = new AbortController();
onScopeDispose(() => submission.abort());

function initial() {
    return {
        profession_name: '', category_id: props.categoryId ?? '', subcategory_id: props.subcategoryId ?? '',
        description: '', alternative_names: '', suggested_skills: '', locale: language.current, justification: '',
    };
}
const form = reactive(initial());
const categories = computed(() => props.categories.map(({ id, name }) => ({ value: id, label: name })));
const parent = computed(() => props.categories.find(({ id }) => id === form.category_id)?.registry_id ?? null);
const children = useReferenceOptions(() => open.value && parent.value ? 'subcategories' : null, {
    locale: () => language.current, parentId: parent,
});
const subcategories = computed(() => children.options.value.map(({ id, label }) => ({ value: id, label })));
const languages = computed(() => language.languages.map(({ code, name, native_name }) => ({ value: code, label: native_name || name })));
const lines = (text: string) => text.split(/\r?\n/u).map((value) => value.trim().replace(/\s+/gu, ' ')).filter(Boolean);
const input = computed(() => ({
    ...form, alternative_names: lines(form.alternative_names), suggested_skills: lines(form.suggested_skills),
}));
const lineIssues = computed(() => {
    const issues: Record<string, string> = {};
    for (const field of ['alternative_names', 'suggested_skills'] as const) {
        const items = input.value[field].map((item) => item.toLowerCase());
        if (new Set(items).size !== items.length) issues[field] = t('jobForm.professionSuggestion.duplicateLine');
    }
    return issues;
});

watch([open, () => form.profession_name.trim(), () => language.current, retry], ([enabled, name, locale], _, onCleanup) => {
    matches.value = [];
    searching.value = false;
    lookupFailed.value = false;
    if (!enabled || name.length < 2) return;
    const controller = new AbortController();
    const timer = setTimeout(async () => {
        searching.value = true;
        try {
            const { data } = await lookupSuggestedProfession(Array.from(name).slice(0, 100).join(''), locale, controller.signal);
            if (!controller.signal.aborted) matches.value = data.data;
        } catch {
            if (!controller.signal.aborted) lookupFailed.value = true;
        } finally {
            if (!controller.signal.aborted) searching.value = false;
        }
    }, searchDebounceMs);
    onCleanup(() => { clearTimeout(timer); controller.abort(); });
});

async function expand() {
    if (saving.value) return;
    sent.value = '';
    if (open.value) {
        open.value = false;
        return;
    }
    if (!started) Object.assign(form, initial());
    started = true;
    open.value = true;
    await nextTick();
    nameField.value?.focus();
}

async function close() {
    open.value = false;
    started = false;
    errors.value = {};
    failure.value = null;
    Object.assign(form, initial());
    await nextTick();
    toggle.value?.$el.focus();
}

function selectCategory(id: number | '') {
    if (id === form.category_id) return;
    form.category_id = id;
    form.subcategory_id = '';
}

async function save() {
    const { category_id, subcategory_id } = form;
    if (saving.value || !category_id || !subcategory_id) return;
    saving.value = true;
    errors.value = {};
    failure.value = null;
    try {
        const { data } = await submitProfessionSuggestion(props.companyId, {
            ...input.value, category_id: Number(category_id), subcategory_id: Number(subcategory_id),
        }, submission.signal);
        if (!submission.signal.aborted) {
            sent.value = data.status;
            saving.value = false;
            await close();
        }
    } catch (reason) {
        if (submission.signal.aborted) return;
        errors.value = validationErrors(reason);
        if (!Object.keys(errors.value).length) failure.value = reason;
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <div class="grid min-w-0 justify-items-start gap-3">
        <UiButton ref="toggle" type="button" icon="add" variant="secondary" :aria-expanded="open" :disabled="saving" @click="expand">
            {{ t('jobForm.professionSuggestion.open') }}
        </UiButton>
        <p v-if="sent" role="status" class="text-sm" :class="sent === 'rejected' ? 'text-danger' : 'text-success'">
            {{ sent === 'pending' ? t('jobForm.professionSuggestion.sent') : t(`enums.profession_suggestion_status.${sent}.label`) }}
        </p>
        <UiCard v-if="open" variant="surface" class="w-full min-w-0 p-4">
            <UiForm validation-route="audience.employer.profession-suggestions.store" :validation-values="input" :validation-issues="lineIssues"
                class="grid min-w-0 gap-4 sm:grid-cols-2" data-test="profession-suggestion" @submit="save">
                <FormErrorSummary :errors="errors" focus-on-error class="sm:col-span-2" />
                <p class="text-sm text-secondary sm:col-span-2">{{ t('jobForm.professionSuggestion.hint') }}</p>
                <FormField id="suggestion-name" name="profession_name" icon="jobs" :label="t('jobForm.professionSuggestion.name')"
                    :error="validation.messages('profession_name')" :disabled="saving" required>
                    <FormInput ref="nameField" v-model="form.profession_name" :pending="searching" minlength="2" maxlength="150" />
                </FormField>
                <FormField id="suggestion-locale" name="locale" icon="languages" :label="t('jobForm.professionSuggestion.locale')"
                    :error="validation.messages('locale')" :disabled="saving" required>
                    <FormSelect v-model="form.locale" flag-kind="language" :options="languages" :clearable="false" />
                </FormField>
                <div v-if="matches.length" role="status" class="min-w-0 wrap-anywhere rounded-md bg-surface-muted p-3 text-sm sm:col-span-2">
                    <p class="font-semibold">{{ t('jobForm.professionSuggestion.duplicates') }}</p>
                    <ul class="mt-1 grid gap-1">
                        <li v-for="match in matches" :key="match.id">{{ match.name }} · {{ match.code }}</li>
                    </ul>
                </div>
                <FormField id="suggestion-category" name="category_id" icon="category" :label="t('common.ui.professional-category')"
                    :error="validation.messages('category_id')" :disabled="saving" required>
                    <FormSelect :model-value="form.category_id" :options="categories" :placeholder="t('candidate.ui.choose')"
                        @update:model-value="selectCategory" />
                </FormField>
                <FormField id="suggestion-subcategory" name="subcategory_id" icon="category" :label="t('common.ui.subcategory')"
                    :error="validation.messages('subcategory_id')" :disabled="saving || !parent" required>
                    <FormSelect v-model="form.subcategory_id" :options="subcategories" :placeholder="t('candidate.ui.choose')"
                        :loading="children.loading.value" />
                </FormField>
                <div v-if="children.error.value || lookupFailed" class="flex flex-wrap items-center gap-2 sm:col-span-2" role="alert">
                    <p class="text-sm text-danger">{{ t('common.reference.unavailable') }}</p>
                    <UiButton type="button" variant="secondary" icon="refresh" @click="children.reload(); retry++">{{ t('common.retry') }}</UiButton>
                </div>
                <FormField id="suggestion-description" name="description" icon="document" class="sm:col-span-2"
                    :label="t('candidate.profile.description')" :error="validation.messages('description')" :disabled="saving" required>
                    <FormTextarea v-model="form.description" maxlength="3000" :rows="3" />
                </FormField>
                <FormField id="suggestion-aliases" name="alternative_names" icon="jobs" :label="t('jobForm.professionSuggestion.aliases')"
                    :description="t('jobForm.professionSuggestion.lines')" :error="validation.messages('alternative_names')" :disabled="saving">
                    <FormTextarea v-model="form.alternative_names" :rows="3" />
                </FormField>
                <FormField id="suggestion-skills" name="suggested_skills" icon="skills" :label="t('jobForm.professionSuggestion.skills')"
                    :description="t('jobForm.professionSuggestion.lines')" :error="validation.messages('suggested_skills')" :disabled="saving">
                    <FormTextarea v-model="form.suggested_skills" :rows="3" />
                </FormField>
                <FormField id="suggestion-justification" name="justification" icon="help" class="sm:col-span-2"
                    :label="t('jobForm.professionSuggestion.justification')" :error="validation.messages('justification')" :disabled="saving" required>
                    <FormTextarea v-model="form.justification" maxlength="1500" :rows="3" />
                </FormField>
                <p v-if="failure" role="alert" class="text-sm text-danger sm:col-span-2">{{ errorMessage(failure) }}</p>
                <div class="flex flex-wrap gap-3 sm:col-span-2">
                    <UiButton icon="send" type="submit" :loading="saving" :disabled="children.loading.value || !!children.error.value">
                        {{ t('jobForm.professionSuggestion.send') }}
                    </UiButton>
                    <UiButton icon="close" type="button" variant="secondary" :disabled="saving" @click="close">{{ t('editor.cancel') }}</UiButton>
                </div>
            </UiForm>
        </UiCard>
    </div>
</template>
