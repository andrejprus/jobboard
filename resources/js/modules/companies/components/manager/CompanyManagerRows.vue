<script setup>
import UiCard from '@/components/ui/UiCard.vue';
import { computed } from 'vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { useLanguageStore } from '@/stores/language';
import CompanyManagerFields from './CompanyManagerFields.vue';

const props = defineProps({
    section: { type: String, required: true },
    fields: { type: Object, required: true },
    options: { type: Object, default: () => ({}) },
    errors: { type: Object, default: () => ({}) },
    defaults: { type: Object, default: () => ({}) },
    limit: { type: Number, required: true },
});
const model = defineModel({ type: Array, required: true });
const { text: t } = useLanguageStore();
const keys = new WeakMap();
let next = 0;
const rowKeys = computed(() => model.value.map((row) => {
    if (!keys.has(row)) keys.set(row, ++next);
    return keys.get(row);
}));

function addRow() {
    model.value.push({ ...props.defaults });
}

function removeRow(index) {
    const [removed] = model.value.splice(index, 1);
    if (!removed?.id) return;
    for (const row of model.value.filter((row) => row.parent_id === removed.id)) row.parent_id = null;
}
</script>

<template>
    <div class="grid gap-4">
        <p v-if="!model.length" class="text-sm text-secondary">{{ t('company.manager.empty') }}</p>
        <UiCard variant="surface" v-for="(row, index) in model" :key="rowKeys[index]" class="min-w-0 space-y-4 p-4">
            <header class="flex flex-wrap items-center justify-between gap-2">
                <UiHeading as="h3" size="sm">{{ row.name || row.label || row.value || t(`company.manager.section.${section}`) }}</UiHeading>
                <UiButton variant="secondary" icon="delete" size="sm" @click="removeRow(index)">{{ t('common.ui.remove') }}</UiButton>
            </header>
            <CompanyManagerFields v-model="model[index]" :fields="fields" :options="{ ...options, parent_id: options.parent_id?.filter((item) => item.value !== row.id) }"
                :errors="errors" :prefix="`${section}.${index}.`" />
            <slot :row="row" :index="index" />
        </UiCard>
        <UiButton variant="secondary" icon="add" class="justify-self-start" :disabled="model.length >= limit" @click="addRow">
            {{ t('company.manager.add') }}
        </UiButton>
    </div>
</template>
