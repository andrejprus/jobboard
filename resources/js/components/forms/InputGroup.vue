<script setup lang="ts">
import { inject, type ComputedRef } from 'vue';
import UiIcon from '../icons/UiIcon.vue';
import { formFieldKey } from './formContext';
import type { IconName } from '../icons/registry';

const field = inject<{ labelId: ComputedRef<string | undefined> } | null>(formFieldKey, null);
defineOptions({ inheritAttrs: false });
defineProps<{ loading?: boolean; invalid?: boolean; icon?: IconName }>();
</script>

<template>
    <div v-bind="$attrs" class="form-input-layout" :aria-busy="loading || undefined" :data-invalid="invalid || undefined">
        <span v-if="icon && !field?.labelId.value" class="form-affix" aria-hidden="true"><UiIcon :name="icon" size="button" /></span>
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
