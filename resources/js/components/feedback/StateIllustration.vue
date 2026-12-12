<script setup lang="ts">
import { computed } from 'vue';
import UiIcon from '../icons/UiIcon.vue';
import type { IconName } from '../icons/registry';

const props = defineProps<{ state: string }>();
const icons: Record<string, IconName> = {
    offline: 'lucide:wifi-off',
    forbidden: 'password',
    'not-found': 'search',
    error: 'warning',
};
const icon = computed(() => icons[props.state] ?? 'lucide:inbox');
</script>

<template>
    <div class="mb-2">
        <UiIcon :name="icon" size="information" color="primary" decorative />
    </div>
</template>
