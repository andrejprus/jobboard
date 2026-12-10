<script setup>
import { useLanguageStore } from '@/stores/language';
import StateBlock from '@/components/feedback/StateBlock.vue';

defineOptions({ inheritAttrs: false });
defineEmits(['retry', 'action']);

const { text: uiText } = useLanguageStore();
</script>

<template>
  <StateBlock :action-label="uiText('jobs.search.retry')" v-bind="$attrs" state="error" class="ui-state" @action="$emit('retry'); $emit('action')">
    <template v-for="(_, name) in $slots" #[name]="values"><slot :name="name" v-bind="values ?? {}" /></template>
  </StateBlock>
</template>
