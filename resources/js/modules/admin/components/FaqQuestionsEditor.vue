<script setup lang="ts">
import UiIcon from '@/components/icons/UiIcon.vue';
import { computed, nextTick } from 'vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import { readFaq, writeFaq, type FaqQuestion } from '@/modules/public/content/faq';

defineProps<{ disabled: boolean }>();
const model = defineModel<Record<string, unknown>>({ required: true });
const { text: t } = useLanguageStore();
const questions = computed(() => readFaq(model.value) ?? []);

function update(index: number, field: keyof FaqQuestion, value: string) {
    model.value = writeFaq(questions.value.map((row, position) => position === index ? { ...row, [field]: value } : row));
}

async function add() {
    const index = questions.value.length;
    model.value = writeFaq([...questions.value, { question: '', answer: '' }]);
    await nextTick();
    document.getElementById(`faq-question-${index}`)?.focus();
}

async function remove(index: number) {
    const remaining = questions.value.filter((_, position) => position !== index);
    model.value = writeFaq(remaining);
    await nextTick();
    document.getElementById(`faq-question-${Math.min(index, remaining.length - 1)}`)?.focus();
}

async function move(index: number, offset: number) {
    const target = index + offset;
    const rows = [...questions.value];
    const [item] = rows.splice(index, 1);
    rows.splice(target, 0, item);
    model.value = writeFaq(rows);
    await nextTick();
    document.getElementById(`faq-question-${target}`)?.focus();
}
</script>

<template>
  <div class="grid gap-4">
    <UiButton icon="add" variant="secondary" class="justify-self-start" :disabled="disabled" @click="add">{{ t('jobs.ui.add-question') }}</UiButton>
    <fieldset v-for="(row, index) in questions" :key="index" class="grid min-w-0 gap-4 rounded-lg border border-subtle p-4" :disabled="disabled">
      <legend class="px-2 text-sm font-semibold text-strong"><UiIcon name="help" class="me-1" decorative /> {{ t('admin.faq.item', undefined, { number: index + 1 }) }}</legend>
      <FormField icon="help" :id="`faq-question-${index}`" :label="t('admin.faq.question')" :disabled="disabled" required>
        <FormInput :model-value="row.question" @update:model-value="update(index, 'question', $event)" />
      </FormField>
      <FormField icon="document" :id="`faq-answer-${index}`" :label="t('admin.faq.answer')" :disabled="disabled" required>
        <FormTextarea :model-value="row.answer" rows="3" @update:model-value="update(index, 'answer', $event)" />
      </FormField>
      <div class="flex flex-wrap gap-2">
        <UiButton icon="trend-up" variant="ghost" size="sm" :disabled="disabled || index === 0" @click="move(index, -1)">{{ t('candidate.ui.move-up') }}</UiButton>
        <UiButton icon="trend-down" variant="ghost" size="sm" :disabled="disabled || index === questions.length - 1" @click="move(index, 1)">{{ t('candidate.ui.move-down') }}</UiButton>
        <UiButton icon="delete" variant="ghost" size="sm" :disabled="disabled || questions.length < 2" @click="remove(index)">{{ t('common.ui.remove') }}</UiButton>
      </div>
    </fieldset>
  </div>
</template>
