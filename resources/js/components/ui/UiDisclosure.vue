<script setup lang="ts">
import { ref, watch } from 'vue';
import { CollapsibleRoot, CollapsibleTrigger } from 'reka-ui';
import UiIcon from '../icons/UiIcon.vue';
import type { IconName } from '../icons/registry';

defineOptions({ inheritAttrs: false });
const props = withDefaults(defineProps<{
    icon?: IconName;
    summary?: string;
    summaryClass?: string;
    collapsible?: boolean;
    open?: boolean;
}>(), { collapsible: true });

// Preserve native form-error expansion, find-in-page and existing toggle listeners.
const expanded = ref(props.open);
watch(() => props.open, value => { expanded.value = value; });
function sync(event: Event) {
    expanded.value = (event.currentTarget as HTMLDetailsElement).open;
}
</script>

<template>
    <CollapsibleRoot v-if="collapsible" v-model:open="expanded" as-child>
        <details v-bind="$attrs" :class="{ 'ui-editor-section': icon }" :open="expanded" @toggle="sync">
            <CollapsibleTrigger as="summary" :class="summaryClass ?? 'cursor-pointer font-semibold text-strong'" @click.prevent>
                <UiIcon v-if="icon" :name="icon" decorative size="navigation" />
                <slot name="summary">{{ summary }}</slot>
                <UiIcon v-if="icon" class="ui-disclosure-chevron" name="lucide:chevron-down" decorative />
            </CollapsibleTrigger>
            <slot />
        </details>
    </CollapsibleRoot>
    <div v-else v-bind="$attrs"><slot /></div>
</template>
