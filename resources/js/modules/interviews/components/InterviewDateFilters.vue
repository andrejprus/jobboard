<script setup>
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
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
    <UiDisclosure :collapsible="collapsible" summary-class="cursor-pointer rounded-sm py-2 text-sm font-medium" :summary="t('candidate.search.filters')">
      <UiForm validation-route="audience.employer.interviews.calendar" class="flex flex-wrap items-start gap-3" @submit="$emit('apply')">
        <FormField name="from" icon="calendar" :label="t('employer.ui.from')"><FormDatePicker v-model="from" :max="to || undefined" /></FormField>
        <FormField name="to" icon="calendar" :label="t('employer.ui.through')">
          <FormSearchActions>
            <FormDatePicker v-model="to" :min="from || undefined" />
            <template #actions>
              <UiButton icon="confirm" type="submit" variant="secondary">{{ t('employer.ui.apply-dates') }}</UiButton>
            </template>
          </FormSearchActions>
        </FormField>
      </UiForm>
    </UiDisclosure>
</template>
