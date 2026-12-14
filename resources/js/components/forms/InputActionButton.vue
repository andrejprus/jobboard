<script setup lang="ts">
import { computed, inject, type Ref } from 'vue';
import { useLanguageStore } from '@/stores/language';
import UiIcon from '../icons/UiIcon.vue';
import UiButton from '../ui/UiButton.vue';
import UiTooltip from '../overlays/UiTooltip.vue';
import type { IconName } from '../icons/registry';
import { inputActions, type InputAction } from './inputActions';
import { formFieldKey } from './formContext';

defineOptions({ inheritAttrs: false });
const props = withDefaults(defineProps<{
    action: InputAction;
    label?: string;
    tooltip?: string;
    icon?: IconName;
    size?: 'xs' | 'sm' | 'md';
    variant?: 'secondary' | 'outline' | 'ghost';
    disabled?: boolean;
    readonly?: boolean;
    loading?: boolean;
    visible?: boolean;
    keepFocus?: boolean;
    href?: string;
}>(), { size: 'sm', visible: true });

const emit = defineEmits<{ click: [MouseEvent] }>();
const { text: t } = useLanguageStore();
const definition = computed(() => Object.hasOwn(inputActions, props.action) ? inputActions[props.action] : undefined);
const field = inject<{
    label?: Readonly<Ref<string | undefined>>;
    actionAppearance?: Readonly<Ref<{
        actionVariant?: typeof props.variant;
        clearIcon?: IconName;
        clearTooltip?: 'action' | 'field';
    } | undefined>>;
} | null>(formFieldKey, null);
const variant = computed(() => props.action === 'remove' ? 'danger' : props.variant ?? (['copy', 'clear', 'reset'].includes(props.action) ? field?.actionAppearance?.value?.actionVariant : undefined) ?? 'ghost');
const icon = computed(() => props.icon ?? (props.action === 'clear' ? field?.actionAppearance?.value?.clearIcon : undefined) ?? definition.value?.icon);
const accessibleName = computed(() => {
    const label = props.label ?? (definition.value ? t(definition.value.label) : '');
    const name = field?.label?.value;

    return props.action === 'clear' && name && field?.actionAppearance?.value?.clearTooltip === 'field'
        ? t('components.inputActions.clearNamed', label, { name })
        : label;
});
const description = computed(() => props.tooltip ?? accessibleName.value);
</script>

<template>
    <UiTooltip v-if="visible && icon && accessibleName" :text="description" placement="top-end" :disabled="disabled || readonly || loading">
        <template #default="{ describedBy }">
            <UiButton v-bind="$attrs" class="ui-icon-button" :data-input-action="action"
                :aria-label="accessibleName" :aria-describedby="tooltip && tooltip !== accessibleName ? describedBy : $attrs['aria-describedby']"
                :size="size" :variant="variant" :disabled="disabled" :readonly="readonly" :loading="loading" :href="href"
                type="button" @mousedown="keepFocus && $event.preventDefault()" @click="emit('click', $event)">
                <template #leading><UiIcon :name="icon" size="button" /></template>
            </UiButton>
        </template>
    </UiTooltip>
</template>
