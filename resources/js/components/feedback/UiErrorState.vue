<script setup>
import { useLanguageStore } from '@/stores/language';
import StateBlock from '@/components/feedback/StateBlock.vue';

defineOptions({ inheritAttrs: false });
defineProps({ state: { type: String, default: 'error' } });
defineEmits(['retry', 'action']);

const { text: uiText } = useLanguageStore();
</script>

<template>
  <StateBlock :action-label="state === 'forbidden' || state === 'not-found' ? '' : uiText('jobs.search.retry')" v-bind="$attrs" :state="state" class="ui-state" @action="$emit('retry'); $emit('action')">
    <template v-for="(_, name) in $slots" #[name]="values"><slot :name="name" v-bind="values ?? {}" /></template>
  </StateBlock>
</template>
