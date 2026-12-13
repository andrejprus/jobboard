<script setup>
import UiForm from '@/components/forms/UiForm.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import FormDatePicker from '@/components/forms/FormDatePicker.vue';
import FormField from '@/components/forms/FormField.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';

defineProps({ collapsible: Boolean });
defineEmits(['apply']);
const language = useLanguageStore();
const { text: t } = language;
const from = defineModel('from', { type: String });
const to = defineModel('to', { type: String });
</script>

<template>
    <component :is="collapsible ? 'details' : 'div'">
      <summary v-if="collapsible" class="cursor-pointer rounded-sm py-2 text-sm font-medium">
        {{ t('candidate.search.filters') }}
      </summary>
      <UiForm validation-route="audience.employer.interviews.calendar" class="flex flex-wrap items-start gap-3" @submit="$emit('apply')">
        <FormField name="from" icon="calendar" :label="t('employer.ui.from')"><FormDatePicker v-model="from" /></FormField>
        <FormField name="to" icon="search" :label="t('employer.ui.through')">
          <FormSearchActions>
            <FormDatePicker v-model="to" />
            <template #actions>
              <UiButton icon="confirm" type="submit" variant="secondary">{{ t('employer.ui.apply-dates') }}</UiButton>
            </template>
          </FormSearchActions>
        </FormField>
      </UiForm>
    </component>
</template>
