<script setup lang="ts">
import { computed, defineAsyncComponent } from 'vue';
import UiForm from '@/components/forms/UiForm.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import FormSearchInput from '@/components/forms/FormSearchInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import copy from '@/localization/fixed/changelog.lt.json';

const FormCalendarAction = defineAsyncComponent(() => import('@/components/forms/FormCalendarAction.vue'));

type Option = { value: string; label: string };
const props = defineProps<{ sectionOptions: Option[]; dateOptions: Option[]; calendarDates: string[]; canClear: boolean; matchCount: number; resultMessage: string; onApply: () => Promise<unknown> }>();
defineEmits<{ clear: [] }>();
const query = defineModel<string>('query', { required: true });
const section = defineModel<keyof typeof copy.sections | ''>('section', { required: true });
const date = defineModel<string>('date', { required: true });
const available = computed(() => new Set(props.calendarDates));
</script>

<template>
  <div class="grid gap-4">
    <UiForm :aria-label="copy.filters.label" class="changelog-filters ui-surface grid gap-4 p-4 sm:p-5"
      @submit="onApply">
      <FormField icon="search" id="changelog-query" name="q" :label="copy.filters.query" class="min-w-0">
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
      <FormField v-if="sectionOptions.length > 2" icon="category" id="changelog-section" name="section" :label="copy.filters.section" class="min-w-0 lg:hidden">
        <FormSelect v-model="section" :clearable="false" :options="sectionOptions" />
      </FormField>
      <FormField icon="calendar" id="changelog-date" name="date" :label="copy.filters.date" class="min-w-0">
        <FormSelect v-model="date" :clearable="false" :options="dateOptions">
          <template #actions="{ locked }">
            <FormCalendarAction :value="date" :disabled="locked || !available.size" :min="calendarDates.at(-1)"
              :max="calendarDates[0]" :is-date-unavailable="day => !available.has(day)" @select="date = $event" />
          </template>
        </FormSelect>
      </FormField>
    </UiForm>

    <p role="status" aria-atomic="true" :class="matchCount ? 'changelog-summary changelog-line gap-2 text-sm text-secondary' : 'sr-only'">
      <UiIcon name="document" /><span>{{ resultMessage }}</span>
    </p>
  </div>
</template>
