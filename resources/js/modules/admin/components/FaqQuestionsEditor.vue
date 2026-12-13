<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import { computed, nextTick, ref, watch } from 'vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormCombobox from '@/components/forms/FormCombobox.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import { useLanguageStore } from '@/stores/language';
import { readFaq, writeFaq, type FaqQuestion } from '@/modules/public/content/faq';
import FaqTranslationReference from './FaqTranslationReference.vue';

defineProps<{ disabled: boolean; locale: string }>();
const model = defineModel<Record<string, unknown>>({ required: true });
const { text: t } = useLanguageStore();
const questions = computed(() => readFaq(model.value) ?? []);
const categories = computed(() => [...new Set(questions.value.map((row) => row.category?.trim()).filter(Boolean))]);
const index = ref(0);
const current = computed(() => questions.value[index.value]);
const incomplete = computed(() => !current.value?.question.trim() || !current.value.answer.trim());
const replacement = ref('');
const options = computed(() => questions.value.map(({ question, category }, value) => ({
    value: String(value), label: [category, question].filter(Boolean).join(' · ') || t('admin.faq.item', undefined, { number: value + 1 }),
})));

watch([index, () => current.value?.category], () => { replacement.value = ''; });
watch(questions, (items) => { if (!items[index.value]) index.value = 0; });

function update(field: keyof FaqQuestion, value: string) {
    model.value = writeFaq(questions.value.map((row, position) => position === index.value ? { ...row, [field]: value } : row));
}

function rename() {
    const category = replacement.value.trim();
    const previous = current.value?.category?.trim();
    if (!category || !previous) return;
    model.value = writeFaq(questions.value.map((row) => row.category?.trim() === previous ? { ...row, category } : row));
    replacement.value = '';
}

async function commit(rows: FaqQuestion[], target: number) {
    model.value = writeFaq(rows);
    index.value = target;
    await nextTick();
    document.getElementById('faq-question')?.focus();
}

function add() {
    const rows = [...questions.value];
    const next = index.value + 1;
    rows.splice(next, 0, { category: current.value.category, question: '', answer: '' });
    return commit(rows, next);
}

function remove() {
    const rows = questions.value.filter((_, position) => position !== index.value);
    return commit(rows, Math.min(index.value, rows.length - 1));
}

function move(offset: number) {
    const target = index.value + offset;
    const rows = [...questions.value];
    const [item] = rows.splice(index.value, 1);
    rows.splice(target, 0, item);
    return commit(rows, target);
}
</script>

<template>
  <div v-if="current" class="grid min-w-0 gap-4">
    <FaqTranslationReference :locale="locale" />
    <FormField icon="search" id="faq-jump" :label="t('public.faq.search')" :disabled="disabled || incomplete">
      <FormCombobox :model-value="String(index)" :options="options" :clearable="false" @update:model-value="index = Number($event)" />
    </FormField>
    <div class="flex flex-wrap items-center gap-2">
      <UiButton icon="back" variant="secondary" size="sm" :disabled="disabled || incomplete || index === 0" @click="index--">{{ t('jobs.search.previous') }}</UiButton>
      <span class="text-sm tabular-nums">{{ index + 1 }} / {{ questions.length }}</span>
      <UiButton icon="lucide:arrow-right" variant="secondary" size="sm" :disabled="disabled || incomplete || index + 1 === questions.length" @click="index++">{{ t('jobs.search.next') }}</UiButton>
      <UiButton icon="add" variant="secondary" size="sm" :disabled="disabled || incomplete" @click="add">{{ t('jobs.ui.add-question') }}</UiButton>
    </div>
    <fieldset class="grid min-w-0 gap-4 rounded-lg border border-subtle p-4" :disabled="disabled">
      <legend class="px-2 text-sm font-semibold text-strong"><UiIcon name="help" class="me-1" decorative /> {{ t('admin.faq.item', undefined, { number: index + 1 }) }}</legend>
      <FormField icon="category" id="faq-current-category" :label="t('admin.faq.category')" :description="t('admin.faq.categoryHint')" :disabled="disabled">
        <FormInput :model-value="current.category ?? ''" :lang="locale" list="faq-categories" autocomplete="off" @update:model-value="update('category', $event)" />
      </FormField>
      <datalist id="faq-categories">
        <option v-for="name in categories" :key="name" :value="name" />
      </datalist>
      <UiDisclosure v-if="current.category?.trim()" :summary="t('admin.faq.rename')" class="text-sm">
        <div class="mt-2 grid gap-2">
          <FormField icon="edit" id="faq-new-name" :label="t('admin.faq.newName')" :disabled="disabled">
            <FormInput v-model="replacement" :lang="locale" />
          </FormField>
          <UiButton icon="edit" variant="secondary" size="sm" class="justify-self-start" :disabled="disabled || !replacement.trim()" @click="rename">{{ t('admin.faq.applyName') }}</UiButton>
        </div>
      </UiDisclosure>
      <FormField icon="help" id="faq-question" :label="t('admin.faq.question')" :disabled="disabled" required>
        <FormInput :model-value="current.question" :lang="locale" @update:model-value="update('question', $event)" />
      </FormField>
      <FormField icon="document" id="faq-answer" :label="t('admin.faq.answer')" :disabled="disabled" required>
        <FormTextarea :model-value="current.answer" :lang="locale" rows="4" @update:model-value="update('answer', $event)" />
      </FormField>
      <UiRegion layout="actions">
        <UiButton icon="trend-up" variant="ghost" size="sm" :disabled="disabled || index === 0" @click="move(-1)">{{ t('candidate.ui.move-up') }}</UiButton>
        <UiButton icon="trend-down" variant="ghost" size="sm" :disabled="disabled || index === questions.length - 1" @click="move(1)">{{ t('candidate.ui.move-down') }}</UiButton>
        <UiButton icon="delete" variant="ghost" size="sm" :disabled="disabled || questions.length < 2" @click="remove">{{ t('common.ui.remove') }}</UiButton>
      </UiRegion>
    </fieldset>
  </div>
</template>
