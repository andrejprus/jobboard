<script lang="ts">
import type { AdminTaxonomyNode, AdminTaxonomyPath } from '@/types/openapi.generated';

export type TaxonomySearchNode = {
    path: AdminTaxonomyPath;
    match?: AdminTaxonomyNode;
    children: TaxonomySearchNode[];
};
</script>

<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue';

defineProps<{ node: TaxonomySearchNode; disabled?: boolean }>();
defineEmits<{ select: [row: AdminTaxonomyPath, trigger: EventTarget | null] }>();
defineSlots<{ match(props: { node: AdminTaxonomyNode; hasPathChildren: boolean }): unknown }>();
</script>

<template>
    <li :data-taxonomy-code="node.match?.code" :data-taxonomy-path="node.children.length ? node.path.registry_id : undefined" class="min-w-0 py-3">
        <slot v-if="node.match" name="match" :node="node.match" :has-path-children="node.children.length > 0" />
        <UiButton v-else variant="ghost" size="sm" icon="category" :disabled="disabled" @click="$emit('select', node.path, $event.currentTarget)">
            <span dir="auto" class="wrap-anywhere">{{ node.path.name }}</span>
        </UiButton>
        <ul v-if="node.children.length" class="mt-2 divide-y divide-border border-s border-border ps-2 sm:ps-4">
            <TaxonomyPathNode v-for="child in node.children" :key="child.path.registry_id" :node="child" :disabled="disabled"
                @select="(row, trigger) => $emit('select', row, trigger)">
                <template #match="props"><slot name="match" v-bind="props" /></template>
            </TaxonomyPathNode>
        </ul>
    </li>
</template>
