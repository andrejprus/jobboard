<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import { computed, nextTick } from 'vue';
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
});
const model = defineModel({ type: Array, required: true });
const { text: t } = useLanguageStore();
const keys = new WeakMap();
let next = 0;
const rowKeys = computed(() => model.value.map((row) => {
    if (!keys.has(row)) keys.set(row, ++next);
    return keys.get(row);
}));

async function addRow() {
    const index = model.value.length;
    model.value.push({ ...props.defaults });
    await nextTick();
    const firstField = Object.keys(props.fields)[0];
    document.getElementById(`company-manager-${props.section}.${index}.${firstField}`)?.focus();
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
        <UiRegion as="section" v-for="(row, index) in model" :key="rowKeys[index]" class="min-w-0 space-y-4 rounded-lg bg-surface-muted p-3 sm:p-4">
            <header class="flex flex-wrap items-center justify-between gap-2">
                <UiHeading as="h3" size="sm" class="min-w-0 wrap-anywhere">{{ row.name || row.label || row.value || t(`company.manager.section.${section}`) }}</UiHeading>
                <UiButton variant="secondary" icon="delete" size="sm" @click="removeRow(index)">{{ t('common.ui.remove') }}</UiButton>
            </header>
            <CompanyManagerFields v-model="model[index]" :fields="fields" :options="{ ...options, parent_id: options.parent_id?.filter((item) => item.value !== row.id) }"
                :errors="errors" :prefix="`${section}.${index}.`" />
            <slot :row="row" :index="index" />
        </UiRegion>
        <UiButton variant="secondary" icon="add" class="justify-self-start" @click="addRow">
            {{ t('company.manager.add') }}
        </UiButton>
    </div>
</template>
