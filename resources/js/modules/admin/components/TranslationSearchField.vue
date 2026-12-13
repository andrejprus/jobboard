<script setup lang="ts">
import FormField from '@/components/forms/FormField.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import FormSearchInput from '@/components/forms/FormSearchInput.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';

const search = defineModel<string>({ required: true });
defineProps<{ id: string; label: string; maxlength: number; clearable: boolean }>();
defineEmits<{ clear: [] }>();
const { text: t } = useLanguageStore();
</script>

<template>
  <div class="flex flex-wrap items-end gap-3">
    <FormField name="q" icon="search" :id="id" class="min-w-0 flex-1" :label="label">
      <FormSearchActions>
        <FormSearchInput v-model="search" :maxlength="maxlength" />
        <template #actions>
          <UiButton icon="search" type="submit" variant="secondary">{{ t('common.ui.search') }}</UiButton>
          <UiButton v-if="clearable" icon="restore" variant="ghost" @click="$emit('clear')"><span class="sr-only sm:not-sr-only">{{ t('admin.translations.clearFilters') }}</span></UiButton>
        </template>
      </FormSearchActions>
    </FormField>
  </div>
</template>
