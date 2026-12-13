<script setup>
import { useLanguageStore } from '@/stores/language';
import { FormField, FormInput, FormSelect } from '@/components/forms';
import UiButton from '@/components/ui/UiButton.vue';

defineProps({ stageDraft: Array, statusOptions: Array });
defineEmits(['move', 'remove']);
const language = useLanguageStore();
const { text: uiText } = language;
</script>

<template>
    <ul class="space-y-3">
      <li v-for="(stage, index) in stageDraft" :key="index" class="grid gap-2 rounded-lg border border-subtle p-3 lg:layout-stage-fields">
        <FormField :name="`stages.${index}.key`" icon="category" :label="uiText('employer.ui.stage-key')" required>
          <FormInput v-model="stage.key" pattern="[a-z][a-z0-9-]*" maxlength="40" :clearable="false" />
        </FormField>
        <FormField :name="`stages.${index}.name`" icon="edit" :label="uiText('employer.ui.display-name')" required>
          <FormInput v-model="stage.name" maxlength="60" :clearable="false" />
        </FormField>
        <FormField :name="`stages.${index}.public_status`" icon="profile" :label="uiText('employer.ui.candidate-status')">
          <FormSelect v-model="stage.public_status" :options="statusOptions" :placeholder="uiText('employer.ui.keep-previous-status')" :empty-value="null" />
        </FormField>
        <div class="self-end flex flex-wrap gap-1">
          <UiButton icon="trend-up" variant="secondary" size="sm" :disabled="index === 0" @click="$emit('move', index, -1)">{{ uiText('employer.ui.up') }}</UiButton>
          <UiButton icon="trend-down" variant="secondary" size="sm" :disabled="index === stageDraft.length - 1" @click="$emit('move', index, 1)">{{ uiText('employer.ui.down') }}</UiButton>
          <UiButton icon="delete" variant="secondary" size="sm" :disabled="stageDraft.length <= 2" @click="$emit('remove', index)">{{ uiText('common.ui.remove') }}</UiButton>
        </div>
      </li>
    </ul>
</template>
