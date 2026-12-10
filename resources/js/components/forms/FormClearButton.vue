<script setup>
import UiIcon from '../icons/UiIcon.vue';
import UiIconButton from '../ui/UiIconButton.vue';
import { useLanguageStore } from '@/stores/language';

defineProps({ label: String });
const { text: t } = useLanguageStore();
</script>

<template>
    <UiIconButton class="form-clear-button" variant="ghost" size="sm" :label="label ?? t('components.clearField')" @mousedown.prevent>
        <UiIcon name="close" size="button" />
    </UiIconButton>
</template>
