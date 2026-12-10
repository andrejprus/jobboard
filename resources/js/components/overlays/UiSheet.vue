<script setup>
import UiModal from './UiModal.vue';

defineOptions({ inheritAttrs: false });
defineProps({ size: { type: String, default: 'lg' } });
</script>

<template>
  <UiModal v-bind="$attrs" placement="bottom" :size="size">
    <template v-for="(_, name) in $slots" #[name]="values"><slot :name="name" v-bind="values ?? {}" /></template>
  </UiModal>
</template>
