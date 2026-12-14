<script setup>
import { toPageUrl } from '@/router/pageAddress';
import { Primitive } from 'reka-ui';
import { computed, inject, ref } from 'vue';
import { trackAction } from '@/api/pendingAction';
import { RouterLink } from 'vue-router';
import UiIcon from '../icons/lazyUiIcon';
import UiSpinner from '../feedback/UiSpinner.vue';

const props = defineProps({
    variant: { type: String, default: 'primary' },
    size: { type: String, default: 'md' },
    type: { type: String, default: 'button' },
    disabled: Boolean,
    readonly: Boolean,
    loading: Boolean,
    ariaHaspopup: { type: [String, Boolean], default: undefined },
    onClick: [Function, Array],
    loadingLabel: String,
    icon: String,
    unstyled: Boolean,
    singleLine: Boolean,
    to: { type: [String, Object], default: undefined },
    href: { type: String, default: undefined },
});
const tone = computed(() => {
    if (['delete', 'lucide:trash', 'lucide:trash-2'].includes(props.icon)) return 'danger';
    if (['save', 'lucide:save'].includes(props.icon)) return 'primary';
    return props.unstyled ? undefined : props.variant;
});
const pending = ref(false);
const formBusy = inject('jobboard:submitting', null);
const busy = computed(() => props.loading || pending.value || (props.type === 'submit' && formBusy?.value));
const inactive = computed(() => props.disabled || props.readonly || busy.value);
function activate(event) {
    if (inactive.value) {
        event.preventDefault();
        return;
    }
    if (!props.onClick) return;
    // Safari does not focus a button on pointer activation. Give the dialog a return target.
    const trigger = event.currentTarget;
    if (props.ariaHaspopup === 'dialog' && document.activeElement !== trigger) {
        trigger.focus({ preventScroll: true });
    }
    if (props.href || props.to) {
        if (Array.isArray(props.onClick)) return Promise.all(props.onClick.map(callback => callback(event)));
        return props.onClick(event);
    }
    return trackAction(() => {
        if (Array.isArray(props.onClick)) return Promise.all(props.onClick.map(callback => callback(event)));
        return props.onClick(event);
    }, value => { pending.value = value; });
}
const element = computed(() => inactive.value ? 'button' : props.to ? RouterLink : props.href ? 'a' : 'button');
const attributes = computed(() => {
    if (element.value === RouterLink) return { to: props.to };
    if (element.value === 'a') return { href: props.href && toPageUrl(props.href) };
    // Keep an asynchronous dialog's return target focused until the modal takes focus.
    if (props.ariaHaspopup === 'dialog' && busy.value && !props.disabled && !props.readonly) {
        return { type: 'button', 'aria-disabled': 'true' };
    }
    return { type: inactive.value ? 'button' : props.type, disabled: inactive.value };
});
</script>

<template>
  <Primitive :as="element" v-bind="attributes" :class="unstyled ? undefined : 'ui-button'" :data-single-line="singleLine || undefined" :data-variant="tone" :data-size="unstyled ? undefined : size"
    :aria-haspopup="ariaHaspopup" :aria-busy="busy || undefined" @click="activate">
    <UiSpinner v-if="busy" size="sm" :label="loadingLabel" />
    <slot v-else name="leading"><UiIcon v-if="icon" :name="icon" :size="size === 'sm' ? 'inline' : 'button'" /></slot>
    <slot />
    <slot v-if="!busy" name="trailing" />
  </Primitive>
</template>
