<script setup>
import UiModal from './UiModal.vue';

defineOptions({ inheritAttrs: false });
defineProps({
    side: { type: String, default: 'right' },
    size: { type: String, default: 'md' },
});
</script>

<template>
  <UiModal v-bind="$attrs" :placement="side === 'left' ? 'left' : 'right'" :size="size">
    <template v-for="(_, name) in $slots" #[name]="values"><slot :name="name" v-bind="values ?? {}" /></template>
  </UiModal>
</template>
