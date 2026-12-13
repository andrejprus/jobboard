<script setup lang="ts" generic="T extends { id: string | number }">
defineProps<{
    items: readonly T[];
    ordered?: boolean;
    itemClass?: string;
    itemTest?: string;
    idPrefix?: string;
    itemKey?: (item: T) => string | number;
}>();
</script>

<template>
    <component :is="ordered ? 'ol' : 'ul'">
        <li v-for="(item, index) in items" :id="idPrefix ? idPrefix + item.id : undefined" :key="itemKey ? itemKey(item) : item.id"
            :class="itemClass" :data-test="itemTest">
            <slot :item="item" :index="index" />
        </li>
    </component>
</template>
