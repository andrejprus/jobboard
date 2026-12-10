<script setup lang="ts">
defineProps<{
    items: { key: string; label: string; value: string }[];
}>();
</script>

<template>
    <dl v-if="items.length" class="ui-description-list">
        <div v-for="item in items" :key="item.key">
            <dt>{{ item.label }}</dt>
            <dd><slot name="value" :item="item">{{ item.value }}</slot></dd>
        </div>
    </dl>
</template>
