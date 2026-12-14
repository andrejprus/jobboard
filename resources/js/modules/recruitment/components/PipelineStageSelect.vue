<script setup lang="ts">
import FormSelect from '@/components/forms/FormSelect.vue';
import { useLanguageStore } from '@/stores/language';

defineProps<{
    candidate: string;
    targets: { value: string; label: string }[];
    disabled: boolean;
}>();
const emit = defineEmits<{ move: [stage: string] }>();
const { text: t } = useLanguageStore();

function choose(stage: unknown) {
    if (typeof stage === 'string' && stage.length) emit('move', stage);
}
</script>

<template>
    <FormSelect searchable icon="ats" v-if="targets.length" model-value="" :options="targets" :disabled="disabled"
        :aria-label="t('components.kanban.moveItem', undefined, { action: t('employer.ui.update-stage'), item: candidate })"
        :placeholder="t('employer.ui.update-stage')" @update:model-value="choose" />
</template>
