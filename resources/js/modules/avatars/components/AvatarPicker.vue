<script setup>
import UiForm from '@/components/forms/UiForm.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import { computed, ref } from 'vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSearchInput from '@/components/forms/FormSearchInput.vue';
import FormRadioGroup from '@/components/forms/FormRadioGroup.vue';
import UiButton from '@/components/ui/UiButton.vue';
import AvatarMediaResults from './AvatarMediaResults.vue';

const props = defineProps({
    modelValue: { type: Object, default: null },
    items: { type: Array, default: () => [] },
    page: { type: Number, default: 1 },
    lastPage: { type: Number, default: 1 },
    validationRoute: String,
    formId: { type: String, required: true },
    userId: { type: Number, required: true },
    selectionError: { type: Array, default: () => [] },
    loading: Boolean,
    disabled: Boolean,
    error: { type: String, default: '' },
    errorState: { type: String, default: 'error' },
    label: { type: String, required: true },
    searchLabel: { type: String, required: true },
    submitLabel: { type: String, required: true },
    emptyMessage: { type: String, required: true },
});
const emit = defineEmits(['update:modelValue', 'search', 'page', 'retry', 'save']);
const search = ref('');
const selection = computed({
    get: () => props.modelValue?.id,
    set: (id) => emit('update:modelValue', props.items.find((item) => item.id === id)),
});
</script>

<template>
  <div class="space-y-3">
    <UiForm :validation-route="validationRoute" class="flex flex-wrap items-end gap-3" @submit="emit('search', search.trim())">
      <FormField name="q" icon="search" class="min-w-0 flex-1 basis-52" :label="searchLabel" :disabled="disabled">
        <FormSearchActions>
          <FormSearchInput v-model="search" maxlength="120" data-autofocus />
          <template #actions>
            <UiButton icon="search" type="submit" variant="secondary" :disabled="disabled">{{ submitLabel }}</UiButton>
          </template>
        </FormSearchActions>
      </FormField>
    </UiForm>
    <UiForm :id="formId" validation-route="audience.admin.avatar-media.assign" :validation-route-params="{ user: userId }"
      :validation-values="{ avatar_asset_id: selection ?? null }" @submit="emit('save')">
      <AvatarMediaResults :loading="loading" :empty="!items.length" :empty-message="emptyMessage" :error="error"
        :error-state="errorState" :page="page" :last-page="lastPage" :disabled="disabled"
        @retry="emit('retry')" @page="emit('page', $event)">
        <FormField name="avatar_asset_id" icon="photo" :error="selectionError" :disabled="disabled">
          <FormRadioGroup v-model="selection" icon="photo" :label="label" :options="items"
            class="grid min-w-0 grid-cols-2 gap-2 sm:grid-cols-3 [&>legend]:sr-only [&_.form-choice]:flex-col
              [&_.form-choice]:rounded-lg [&_.form-choice]:border [&_.form-choice]:border-control [&_.form-choice]:bg-surface
              [&_.form-choice]:p-2 [&_.form-choice]:text-center [&_.form-choice:has(:checked)]:border-info-line
              [&_.form-choice:has(:checked)]:bg-info-surface">
            <template #option="{ option }">
              <span class="flex max-w-full flex-col items-center gap-2">
                <UiAvatar :name="option.name" :src="option.preview_url" :size="64" decorative />
                <span class="max-w-full wrap-anywhere text-sm">{{ option.name }}</span>
              </span>
            </template>
          </FormRadioGroup>
        </FormField>
      </AvatarMediaResults>
    </UiForm>
  </div>
</template>
