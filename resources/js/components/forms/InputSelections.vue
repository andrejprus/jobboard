<script setup lang="ts" generic="Item extends { value: string | number | boolean; label: string; removeLabel?: string }">
import { computed, ref, useId, watch } from 'vue';
import { useLanguageStore } from '@/stores/language';
import InputActionButton from './InputActionButton.vue';
import UiButton from '../ui/UiButton.vue';

const props = defineProps<{ items: readonly Item[]; label?: string; locked?: boolean }>();
const emit = defineEmits<{ remove: [item: Item] }>();
defineSlots<{ default?(props: { item: Item }): unknown; entry?(props: { item: Item }): unknown }>();
const { text: t } = useLanguageStore();
const listId = useId();
const collapsedLimit = 3;
const expanded = ref(false);
const additional = computed(() => Math.max(0, props.items.length - collapsedLimit));
const visible = computed(() => expanded.value ? props.items : props.items.slice(0, collapsedLimit));

watch(additional, (count) => {
    if (!count) expanded.value = false;
});
</script>

<template>
    <div v-if="items.length" class="form-stack">
        <ul :id="listId" class="form-chip-list" :aria-label="label ?? t('components.selection.selected')">
            <template v-for="item in visible" :key="`${typeof item.value}:${item.value}`">
                <slot name="entry" :item="item">
                    <li class="form-chip">
                        <span class="min-w-0 wrap-anywhere"><slot :item="item">{{ item.label }}</slot></span>
                        <InputActionButton v-if="!locked" action="remove" :label="item.removeLabel ?? t('common.actions.removeNamed', undefined, { name: item.label })"
                            @click="emit('remove', item)" />
                    </li>
                </slot>
            </template>
        </ul>
        <UiButton :icon="expanded ? 'collapse' : 'expand'" v-if="additional" type="button" variant="ghost" size="sm" class="justify-self-start" :aria-controls="listId"
            :aria-expanded="expanded" @click="expanded = !expanded">
            {{ expanded ? t('components.selection.fewer') : t('components.selection.more', undefined, { count: additional }) }}
        </UiButton>
    </div>
</template>
