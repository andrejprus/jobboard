<script setup>
import StateBlock from '@/components/feedback/StateBlock.vue';

defineOptions({ inheritAttrs: false });
defineEmits(['action']);
</script>

<template>
  <StateBlock v-bind="$attrs" state="empty" class="ui-state" @action="$emit('action')">
    <template v-for="(_, name) in $slots" #[name]="values"><slot :name="name" v-bind="values ?? {}" /></template>
  </StateBlock>
</template>
