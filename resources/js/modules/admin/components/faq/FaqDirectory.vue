<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import UiEmptyState from '@/components/feedback/UiEmptyState.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIconButton from '@/components/ui/UiIconButton.vue';
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import FormField from '@/components/forms/FormField.vue';
import FormAutocomplete from '@/components/forms/FormAutocomplete.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import { formatNumber } from '@/localization/format';
import type { FaqQuestion } from '@/modules/public/content/faq';
import { useLanguageStore } from '@/stores/language';

const props = defineProps<{ rows: FaqQuestion[]; locale: string; busy: boolean }>();
const emit = defineEmits<{ edit: [index: number, mode: string] }>();
const language = useLanguageStore();
const { text: t } = language;
const query = ref('');
const selected = ref('');
const fold = (text: string) => text.toLowerCase().normalize('NFD').replace(/\p{M}/gu, '');
const list = computed(() => props.rows.map((row, index) => {
    const category = row.category?.trim() || '';
    return { ...row, index, category, searchable: fold([category, row.question, row.answer].join(' ')) };
}));
const groups = computed(() => {
    const words = fold(query.value.trim()).split(/\s+/u);
    const entries = new Map<string, typeof list.value>();
    for (const row of list.value) {
        if (!entries.has(row.category)) entries.set(row.category, []);
        if (words.every(word => row.searchable.includes(word))) entries.get(row.category)?.push(row);
    }
    return Array.from(entries, ([category, items]) => ({
        category, value: 'group:' + category, label: category || t('admin.faq.uncategorized'), items,
    }));
});
const choices = computed(() => groups.value.map(({ value, label, items }) => ({ value, label, count: items.length })));
const visible = computed(() => groups.value.filter(({ value, items }) => items.length && (!selected.value || value === selected.value)));
const suggestions = computed(() => visible.value.flatMap(({ label, items }) =>
    items.map(({ question, answer }) => ({
        value: question, group: label, icon: 'help', keywords: [label, answer],
    }))));
const count = computed(() => visible.value.reduce((sum, group) => sum + group.items.length, 0));
const categoryIndex = computed(() => selected.value ? list.value.findIndex(row => 'group:' + row.category === selected.value) : 0);
watch(categoryIndex, index => { if (index < 0) selected.value = ''; });
function reset() {
    selected.value = '';
    query.value = '';
    document.getElementById('admin-faq-search')?.focus();
}
</script>

<template>
    <UiRegion class="faq-directory">
        <UiRegion class="faq-directory-filters">
            <FormField icon="search" id="admin-faq-search" :label="t('public.faq.search')">
                <FormAutocomplete v-model="query" type="search" icon="search" :suggestions="suggestions"
                    :min-chars="1" :lang="locale" />
            </FormField>
            <FormField icon="category" id="admin-faq-category" :label="t('admin.faq.category')">
                <FormSelect v-model="selected" :options="choices" :placeholder="t('public.faq.allCategories')" />
            </FormField>
            <UiIconButton icon="lucide:rotate-ccw" variant="secondary" :disabled="!query && !selected"
                :label="t('admin.translations.clearFilters')" @click="reset" />
        </UiRegion>
        <UiRegion layout="toolbar" class="faq-admin-actions">
            <UiHeading as="h2" size="sm">
                <UiIcon name="help" size="button" />
                {{ t('public.faq.questions') }}
                <span class="faq-admin-count" role="status">{{ formatNumber(count, undefined, language.current) }} / {{ rows.length }}</span>
            </UiHeading>
            <UiRegion layout="actions">
                <UiButton icon="lucide:folder-plus" size="sm" variant="secondary" :disabled="busy" aria-haspopup="dialog"
                    @click="emit('edit', rows.length - 1, 'category')">{{ t('admin.faq.addCategory') }}</UiButton>
                <UiButton icon="add" size="sm" variant="secondary" :disabled="busy" aria-haspopup="dialog"
                    @click="emit('edit', categoryIndex, 'question')">{{ t('jobs.ui.add-question') }}</UiButton>
            </UiRegion>
        </UiRegion>
        <UiEmptyState v-if="!count" :title="t('public.faq.empty')" :action-label="t('admin.translations.clearFilters')" @action="reset" />
        <UiRegion v-for="group in visible" :key="group.value" as="section" class="faq-admin-group">
            <UiRegion layout="toolbar" class="faq-group-title">
                <UiHeading as="h3" size="sm">
                    <UiIcon name="category" size="inline" />
                    <span :lang="group.category ? locale : undefined" dir="auto">{{ group.label }}</span>
                    <span class="faq-admin-count">{{ group.items.length }}</span>
                </UiHeading>
                <UiIconButton v-if="group.category" icon="lucide:folder-pen" variant="ghost" size="sm" aria-haspopup="dialog"
                    :label="t('admin.faq.rename') + ' · ' + group.label" :disabled="busy" @click="emit('edit', group.items[0].index, 'group')" />
            </UiRegion>
            <ul>
                <li v-for="row in group.items" :key="row.index + row.question" class="faq-admin-row">
                    <UiDisclosure :summary="row.question" :lang="locale" dir="auto">
                        <template #summary><UiIcon name="help" class="me-1" decorative /> {{ row.question }}</template>
                        <p>{{ row.answer }}</p>
                    </UiDisclosure>
                    <UiIconButton icon="edit" variant="ghost" size="sm" aria-haspopup="dialog" :disabled="busy"
                        :label="t('common.ui.edit') + ' · ' + row.question" @click="emit('edit', row.index, 'edit')" />
                </li>
            </ul>
        </UiRegion>
    </UiRegion>
</template>
