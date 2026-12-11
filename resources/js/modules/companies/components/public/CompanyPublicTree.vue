<script setup>
import { computed } from 'vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import CompanyPublicBranch from './CompanyPublicBranch.vue';

const props = defineProps({ items: { type: Array, required: true }, icon: { type: String, default: 'team' }, heading: String });
const roots = computed(() => {
    const rows = new Map(props.items.map((row) => [row.id, { ...row, children: [] }]));
    const forest = [];
    for (const row of rows.values()) {
        const parent = rows.get(row.parent_id);
        if (parent) parent.children.push(row);
        else forest.push(row);
    }
    return forest;
});
</script>

<template>
    <section v-if="roots.length" class="ui-section-flow">
        <UiHeading as="h2" size="md">{{ heading }}</UiHeading>
        <ol class="space-y-2">
            <CompanyPublicBranch v-for="root in roots" :key="root.id" :node="root" :icon="icon" class="ui-surface p-4" />
        </ol>
    </section>
</template>
