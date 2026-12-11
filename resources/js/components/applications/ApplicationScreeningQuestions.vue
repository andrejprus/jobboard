<script setup lang="ts">
import UiIcon from '@/components/icons/UiIcon.vue';
import { ScreeningQuestionType } from '@/generated/enums';
import { FormError, FormField, FormInput, FormMultiSelect, FormNumberInput, FormSelect, FormTextarea } from '@/components/forms';
import { useLanguageStore } from '@/stores/language';
import type { PublicScreeningQuestion } from '@/types/openapi.generated';

const props = defineProps<{
    questions: (PublicScreeningQuestion & { id: string | number })[];
    groupId: string;
    disabled: boolean;
    errors: Record<string, string[]>;
}>();
const answers = defineModel<Record<string, string | number | boolean | string[] | null>>({ required: true });
const { text: t } = useLanguageStore();

const controls = {
    [ScreeningQuestionType.Textarea]: FormTextarea,
    [ScreeningQuestionType.Number]: FormNumberInput,
    [ScreeningQuestionType.Boolean]: FormSelect,
    [ScreeningQuestionType.Single]: FormSelect,
    [ScreeningQuestionType.Multiple]: FormMultiSelect,
    [ScreeningQuestionType.Text]: FormInput,
};

function options(question: PublicScreeningQuestion) {
    if (question.type === ScreeningQuestionType.Boolean) return { options: [
        { value: '1', label: t('jobs.ui.yes') }, { value: '0', label: t('jobs.ui.no') },
    ], placeholder: t('jobs.ui.choose-an-answer') };

    if (question.type === ScreeningQuestionType.Single || question.type === ScreeningQuestionType.Multiple) {
        return {
            options: (question.choices ?? []).map((value) => ({ value, label: value })),
            ...(question.type === ScreeningQuestionType.Single ? { placeholder: t('jobs.ui.choose-an-answer') } : {}),
        };
    }

    if (question.type === ScreeningQuestionType.Number) return { min: question.min, max: question.max };

    return { maxlength: question.max_length ?? 2000 };
}

function questionErrors(id: string | number) {
    const field = `screening_answers.${id}`;

    return props.errors[field] ?? Object.entries(props.errors).flatMap(([key, messages]) => key.startsWith(`${field}.`) ? messages : []);
}
</script>

<template>
    <fieldset v-if="questions.length || errors.screening_answers?.length" :id="groupId" tabindex="-1" class="grid gap-3"
        :aria-describedby="errors.screening_answers?.length ? `${groupId}-error` : undefined">
        <legend class="mb-2 font-semibold"><UiIcon name="document" class="me-1" decorative /> {{ t('common.ui.screening-questions') }}</legend>
        <FormError v-if="errors.screening_answers?.length" :id="`${groupId}-error`" :messages="errors.screening_answers" />
        <FormField icon="category" v-for="(question, index) in questions" :id="`${groupId}-${index}`" :key="question.id" :label="question.label"
            :name="`screening_answers.${question.id}`" :error="questionErrors(question.id)" :required="question.required" :disabled="disabled">
            <component :is="controls[question.type] ?? FormInput" v-model="answers[question.id]" v-bind="options(question)" />
        </FormField>
    </fieldset>
</template>
