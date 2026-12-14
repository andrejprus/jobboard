<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import FormAutocomplete from '@/components/forms/FormAutocomplete.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import { useLanguageStore } from '@/stores/language';
import type { FaqQuestion } from '@/modules/public/content/faq';
import FaqTranslationReference from './FaqTranslationReference.vue';
import { useFaqRows } from './faq/useFaqRows';

const props = defineProps<{ disabled: boolean; locale: string; initialIndex?: number; mode?: string }>();
const model = defineModel<Record<string, unknown>>({ required: true });
const { text: t } = useLanguageStore();
const {
    rows, index, current, category, groups, categoryIndex, incomplete, creatingCategory,
    select, update, add, remove, move, moveCategory, rename, copy,
} = useFaqRows(model, props);
const replacement = ref('');
const pending = ref<'question' | 'category' | null>(null);
const translation = ref<FaqQuestion | null>(null);
const options = computed(() => rows.value.map(({ question, category }, value) => ({
    value: String(value), label: [category, question].filter(Boolean).join(' · ') || t('admin.faq.item', undefined, { number: value + 1 }),
})));
// Exclude the transient category being typed unless another question uses it.
const names = computed(() => [...new Set(rows.value.flatMap((row, position) => {
    const name = row.category?.trim();
    return position !== index.value && name ? [name] : [];
}))]);
const field = computed(() => 'body_document.content.' + index.value);
const canRename = computed(() => replacement.value.trim() && replacement.value.trim() !== category.value);
watch([index, category], () => { replacement.value = ''; });

function confirmRemoval() {
    if (pending.value === 'category') void rename('');
    else void remove();
    pending.value = null;
}

function requestCopy(row: FaqQuestion) {
    if (!current.value.question.trim() && !current.value.answer.trim()) void copy(row);
    else translation.value = row;
}
</script>

<template>
    <div v-if="current" class="faq-editor">
        <FormField icon="search" id="faq-jump" :label="t('public.faq.search')" :disabled="disabled || incomplete">
            <FormSelect icon="search" :model-value="String(index)" :options="options" :clearable="false" :lang="locale"
                @update:model-value="select(Number($event))" />
        </FormField>
        <UiRegion class="faq-editor-actions">
            <UiRegion layout="actions">
                <UiButton icon="lucide:arrow-left" variant="ghost" size="sm" :disabled="disabled || incomplete || index === 0" @click="select(index - 1)">{{ t('jobs.search.previous') }}</UiButton>
                <span class="faq-admin-count" role="status">{{ index + 1 }} / {{ rows.length }}</span>
                <UiButton icon="lucide:arrow-right" variant="ghost" size="sm" :disabled="disabled || incomplete || index + 1 === rows.length" @click="select(index + 1)">{{ t('jobs.search.next') }}</UiButton>
            </UiRegion>
            <UiButton icon="add" variant="secondary" size="sm" :disabled="disabled || incomplete" @click="add()">{{ t('jobs.ui.add-question') }}</UiButton>
        </UiRegion>
        <FaqTranslationReference :locale="locale" :disabled="disabled" @copy="requestCopy" />
        <fieldset :disabled="disabled">
            <legend class="px-2 text-sm font-semibold text-strong"><UiIcon name="help" class="me-1" decorative /> {{ t('admin.faq.item', undefined, { number: index + 1 }) }}</legend>
            <FormField icon="category" id="faq-current-category" :name="field + '.category'" :label="t('admin.faq.category')" :description="t('admin.faq.categoryHint')" :disabled="disabled" :required="creatingCategory">
                <FormAutocomplete icon="category" :model-value="current.category ?? ''" :lang="locale"
                    :suggestions="names" @update:model-value="update('category', $event ?? '')" />
            </FormField>
            <UiDisclosure v-if="category" :open="mode === 'group'" :summary="t('admin.faq.rename')" class="faq-tools text-sm">
                <template #summary><UiIcon name="lucide:folder-pen" class="me-1" decorative /> {{ t('admin.faq.rename') }}</template>
                <div class="grid min-w-0 gap-3 pt-3">
                    <FormField icon="edit" id="faq-new-name" :label="t('admin.faq.newName')" :disabled="disabled">
                        <FormInput v-model="replacement" :lang="locale" @keydown.enter.prevent="canRename && rename(replacement)" />
                    </FormField>
                    <UiButton icon="edit" variant="secondary" size="sm" class="justify-self-start" :disabled="disabled || !canRename" @click="rename(replacement)">{{ t('admin.faq.applyName') }}</UiButton>
                    <UiRegion layout="actions">
                        <UiButton icon="lucide:arrow-up" size="sm" variant="ghost" :disabled="disabled || categoryIndex <= 0" @click="moveCategory(-1)">{{ t('admin.faq.categoryUp') }}</UiButton>
                        <UiButton icon="lucide:arrow-down" size="sm" variant="ghost" :disabled="disabled || categoryIndex + 1 >= groups.length" @click="moveCategory(1)">{{ t('admin.faq.categoryDown') }}</UiButton>
                        <UiButton icon="delete" variant="ghost" size="sm" :disabled="disabled" aria-haspopup="dialog" @click="pending = 'category'">{{ t('admin.faq.removeCategory') }}</UiButton>
                    </UiRegion>
                </div>
            </UiDisclosure>
            <FormField icon="help" id="faq-question" :name="field + '.question'" :label="t('admin.faq.question')" :disabled="disabled" required>
                <FormInput :model-value="current.question" :lang="locale" @update:model-value="update('question', $event)" />
            </FormField>
            <FormField icon="document" id="faq-answer" :name="field + '.answer'" :label="t('admin.faq.answer')" :disabled="disabled" required>
                <FormTextarea :model-value="current.answer" :lang="locale" rows="5" @update:model-value="update('answer', $event)" />
            </FormField>
            <UiRegion layout="actions">
                <UiButton icon="lucide:arrow-up" variant="ghost" size="sm" :disabled="disabled || index === 0" @click="move(-1)">{{ t('candidate.ui.move-up') }}</UiButton>
                <UiButton icon="lucide:arrow-down" variant="ghost" size="sm" :disabled="disabled || index === rows.length - 1" @click="move(1)">{{ t('candidate.ui.move-down') }}</UiButton>
                <UiButton icon="delete" variant="ghost" size="sm" :disabled="disabled || rows.length < 2"
                    :aria-haspopup="current.question.trim() || current.answer.trim() ? 'dialog' : undefined"
                    @click="current.question.trim() || current.answer.trim() ? pending = 'question' : remove()">{{ t('common.ui.remove') }}</UiButton>
            </UiRegion>
        </fieldset>
        <UiConfirmDialog v-if="pending" open :title="t('common.ui.confirm-removal')"
            :description="pending === 'category' ? category + ' · ' + t('admin.faq.keepQuestions') : current.question || current.answer"
            confirm-icon="delete" :confirm-label="t('common.ui.remove')" @cancel="pending = null" @confirm="confirmRemoval" />
        <UiConfirmDialog v-if="translation" open :title="t('admin.translations.copySource')" :description="translation.question"
            confirm-icon="lucide:copy" :confirm-label="t('admin.translations.copySource')" variant="primary" @cancel="translation = null" @confirm="copy(translation); translation = null" />
    </div>
</template>
