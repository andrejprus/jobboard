<script setup lang="ts">
import UiDescriptionItem from './UiDescriptionItem.vue';
import { fieldIcon } from '@/components/forms/fieldIcons';
defineProps<{
    items?: { key: string; label: string; value: string }[];
}>();
</script>

<template>
    <dl v-if="!items && $slots.default"><slot /></dl>
    <dl v-else-if="items?.length" class="ui-description-list">
        <UiDescriptionItem v-for="item in items" :key="item.key" :label="item.label" :icon="fieldIcon(item.key)">
            <slot name="value" :item="item">{{ item.value }}</slot>
        </UiDescriptionItem>
    </dl>
</template>
