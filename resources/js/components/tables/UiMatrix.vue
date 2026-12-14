<script setup lang="ts" generic="Column extends { id?: number | string; label?: string }, Row">
defineProps<{
    caption: string;
    columns: readonly Column[];
    rows: readonly Row[];
    rowHeading?: string;
}>();
</script>

<template>
    <table class="ui-matrix w-full divide-y divide-subtle text-left text-sm">
        <caption class="sr-only">{{ caption }}</caption>
        <thead>
            <tr>
                <th v-if="rowHeading" scope="col" class="p-2">{{ rowHeading }}</th>
                <th v-for="(column, index) in columns" :key="column.id ?? index" scope="col" class="p-2">
                    <slot name="heading" :column="column">{{ column.label }}</slot>
                </th>
            </tr>
        </thead>
        <tbody class="divide-y divide-subtle">
            <tr v-for="(row, index) in rows" :key="index">
                <th v-if="rowHeading" scope="row" class="p-2 font-medium">{{ row }}</th>
                <td v-for="(column, position) in columns" :key="column.id ?? position" class="p-2">
                    <slot :row="row" :column="column" :position="position" />
                </td>
            </tr>
        </tbody>
    </table>
</template>
