<script setup lang="ts">
import FormField from '@/components/forms/FormField.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import FormAutocomplete from '@/components/forms/FormAutocomplete.vue';
import type { Suggestions } from '@/components/forms/autocomplete';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';

const search = defineModel<string>({ required: true });
defineProps<{
    id: string;
    label: string;
    maxlength: number;
    clearable: boolean;
    suggestions: Suggestions;
    contextKey: string;
    pending: boolean;
}>();
defineEmits<{ clear: [] }>();
const { text: t } = useLanguageStore();
</script>

<template>
  <div class="flex flex-wrap items-end gap-3">
    <FormField name="q" icon="search" :id="id" class="min-w-0 flex-1" :label="label">
      <FormSearchActions>
        <FormAutocomplete v-model="search" type="search" icon="search" dir="auto" :maxlength="maxlength"
          :suggestions="suggestions" :context-key="contextKey" :pending="pending" :min-chars="2" />
        <template #actions>
          <UiButton icon="search" type="submit" variant="secondary">{{ t('common.ui.search') }}</UiButton>
          <UiButton v-if="clearable" icon="restore" variant="ghost" @click="$emit('clear')"><span class="sr-only sm:not-sr-only">{{ t('admin.translations.clearFilters') }}</span></UiButton>
        </template>
      </FormSearchActions>
    </FormField>
  </div>
</template>
