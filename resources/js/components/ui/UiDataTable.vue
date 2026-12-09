<script setup>
import DataTable from '@/components/tables/DataTable.vue';

defineOptions({ inheritAttrs: false });
const emit = defineEmits(['sort', 'update:page', 'retry']);
</script>

<template>
  <DataTable v-bind="$attrs" class="ui-table" @sort="emit('sort', $event)" @update:page="emit('update:page', $event)" @retry="emit('retry')">
    <template v-for="(_, name) in $slots" #[name]="values"><slot :name="name" v-bind="values ?? {}" /></template>
  </DataTable>
</template>
