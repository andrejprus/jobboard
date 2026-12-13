<script setup lang="ts">
import UiForm from '@/components/forms/UiForm.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import FormSearchInput from '@/components/forms/FormSearchInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import copy from '@/localization/fixed/changelog.lt.json';

type Option = { value: string; label: string };
defineProps<{ sectionOptions: Option[]; dateOptions: Option[]; canClear: boolean; matchCount: number; resultMessage: string; onApply: () => Promise<unknown> }>();
defineEmits<{ clear: [] }>();
const query = defineModel<string>('query', { required: true });
const section = defineModel<keyof typeof copy.sections | ''>('section', { required: true });
const date = defineModel<string>('date', { required: true });
</script>

<template>
  <div class="grid gap-4">
    <UiForm :aria-label="copy.filters.label" class="ui-surface grid gap-4 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-4"
      @submit="onApply">
      <FormField icon="search" id="changelog-query" :label="copy.filters.query" class="min-w-0 sm:col-span-2">
        <FormSearchActions>
          <FormSearchInput v-model="query" :clearable="false" />
          <template #actions>
            <UiButton type="submit" icon="filters" :aria-label="copy.filters.apply">
              <span class="hidden sm:inline">{{ copy.filters.apply }}</span>
            </UiButton>
            <UiButton v-if="canClear" variant="secondary" icon="refresh" :aria-label="copy.filters.clear" @click="$emit('clear')">
              <span class="hidden sm:inline">{{ copy.filters.clear }}</span>
            </UiButton>
          </template>
        </FormSearchActions>
      </FormField>
      <FormField icon="category" id="changelog-section" :label="copy.filters.section" class="min-w-0">
        <FormSelect v-model="section" :clearable="false" :options="sectionOptions" />
      </FormField>
      <FormField icon="calendar" id="changelog-date" :label="copy.filters.date" class="min-w-0">
        <FormSelect v-model="date" :clearable="false" :options="dateOptions" />
      </FormField>
    </UiForm>

    <p role="status" aria-atomic="true" :class="matchCount ? 'changelog-line gap-2 text-sm text-secondary' : 'sr-only'">
      <UiIcon name="document" /><span>{{ resultMessage }}</span>
    </p>
    <StateBlock v-if="!matchCount" :title="copy.results.none" :message="copy.results.hint" />
  </div>
</template>
