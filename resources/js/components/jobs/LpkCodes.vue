<script setup lang="ts">
import { computed } from 'vue';
import UiIcon from '../icons/UiIcon.vue';

const props = defineProps<{ code: string; sodraCode: string }>();
// Official classification identifiers keep their order and leading zeroes in every locale.
const identifiers = computed(() => `LPK 2023 · ${props.code} / 1-SD K6 · ${props.sodraCode}`);
</script>

<template>
    <p class="flex items-center gap-2 tabular-nums">
        <UiIcon name="verification" /><bdi dir="ltr">{{ identifiers }}</bdi>
    </p>
</template>
