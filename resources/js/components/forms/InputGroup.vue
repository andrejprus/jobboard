<script setup lang="ts">
import { inject, watch, type ComputedRef } from 'vue';
import UiIcon from '../icons/UiIcon.vue';
import { formFieldKey } from './formContext';
import type { IconName } from '../icons/registry';

const field = inject<{ icon: ComputedRef<IconName | undefined>; useInlineIcon?: () => () => void } | null>(formFieldKey, null);
defineOptions({ inheritAttrs: false });
const props = defineProps<{ loading?: boolean; invalid?: boolean; icon?: IconName }>();

watch(() => Boolean(props.icon), (present, _, onCleanup) => {
    if (present && field?.useInlineIcon) onCleanup(field.useInlineIcon());
}, { immediate: true });
</script>

<template>
    <div v-bind="$attrs" class="form-input-layout" :aria-busy="loading || undefined" :data-invalid="invalid || undefined">
        <span v-if="icon" class="form-affix" aria-hidden="true"><UiIcon :name="icon === 'edit' || icon === 'category' ? field?.icon.value ?? icon : icon" size="button" /></span>
        <slot name="prefix" />
        <slot name="leading" />
        <slot />
        <slot name="suffix" />
        <div v-if="$slots.trailing || $slots.actions" class="form-input-actions">
            <slot name="actions" />
            <slot name="trailing" />
        </div>
    </div>
    <slot name="description" />
    <slot name="error" />
    <slot name="footer" />
</template>
