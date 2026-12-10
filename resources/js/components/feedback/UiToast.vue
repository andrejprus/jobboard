<script setup>
import { onScopeDispose, ref, watch } from 'vue';
import UiAlert from './UiAlert.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    open: { type: Boolean, default: true },
    duration: { type: Number, default: 0 },
    dismissible: { type: Boolean, default: true },
});
const emit = defineEmits(['dismiss', 'update:open']);
const visible = ref(props.open);
let timer;

function dismiss() {
    visible.value = false;
    emit('update:open', false);
    emit('dismiss');
}

function pause() {
    clearTimeout(timer);
}

function resume() {
    pause();
    if (visible.value && props.duration > 0) timer = setTimeout(dismiss, props.duration);
}

watch(() => [props.open, props.duration], () => {
    visible.value = props.open;
    resume();
}, { immediate: true });
onScopeDispose(pause);
</script>

<template>
  <UiAlert v-if="visible" v-bind="$attrs" class="ui-toast" :dismissible="dismissible" announce @dismiss="dismiss"
    @mouseenter="pause" @mouseleave="resume" @focusin="pause" @focusout="resume">
    <template v-for="(_, name) in $slots" #[name]="values"><slot :name="name" v-bind="values ?? {}" /></template>
  </UiAlert>
</template>
