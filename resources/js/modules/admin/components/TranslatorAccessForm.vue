<script setup lang="ts">
import AdminCatalogLookup from './AdminCatalogLookup.vue';
import { useAuthStore } from '@/stores/auth';
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import FormGroup from '@/components/forms/FormGroup.vue';
import { computed } from 'vue';
import { useFieldValidation } from '@/components/forms/validationErrors';
import { TranslationDomain } from '@/generated/enums';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiForm from '@/components/forms/UiForm.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import { FormErrorSummary } from '@/components/forms';
import UiButton from '@/components/ui/UiButton.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { useLanguageStore } from '@/stores/language';

const auth = useAuthStore();
const userId = defineModel<number | null>('userId', { required: true });
const locales = defineModel<string[]>('locales', { required: true });
const domains = defineModel<string[]>('domains', { required: true });
const props = defineProps<{
    languages: { code: string; name: string; native_name?: string | null }[];
    busy: boolean;
    saved: boolean;
    error: string;
    errors: Record<string, string[]>;
    submit: () => void;
}>();
const { text: uiText } = useLanguageStore();
const grantValidation = useFieldValidation(() => props.errors);
const domainOptions = computed(() => Object.values(TranslationDomain).map((value) => ({ value, label: uiText(`enums.translation_domain.${value}.label`) })));
</script>

<template>
  <UiDisclosure class="ui-surface space-y-4 p-5" summary-class="cursor-pointer font-semibold" :summary="uiText('translations.settings.translator_access')">
    <UiForm validation-route="audience.admin.translation-grants.update" class="ui-editor-form" @submit="submit">
      <FormErrorSummary :errors="errors" focus-on-error />
      <FormField icon="profile" name="user_id" :label="uiText(auth.can('admin.users') ? 'candidate.ui.account' : 'translations.settings.account_id')" :error="errors.user_id" :loading="busy" required>
        <AdminCatalogLookup v-if="auth.can('admin.users')" v-model="userId" source="users" />
        <FormInput v-else v-model="userId" type="number" min="1" />
      </FormField>
      <p>{{ uiText('translations.settings.any_scope') }}</p>
      <FormGroup class="ui-editor-group" icon="languages" :legend="uiText('translations.settings.locales')">
        <FormField name="locales" :error="grantValidation.messages('locales')" :loading="busy" class="ui-wrap gap-3">
          <FormCheckbox icon="languages" v-for="row in languages" :key="row.code" :id="`grant-locales-${row.code}`" v-model="locales" :value="row.code"><UiFlagLabel :locale="row.code" :label="row.native_name ?? row.name" /></FormCheckbox>
        </FormField>
      </FormGroup>
      <FormGroup class="ui-editor-group" icon="link" :legend="uiText('translations.settings.domains')">
        <FormField name="domains" :error="grantValidation.messages('domains')" :loading="busy" class="ui-wrap gap-3">
          <FormCheckbox icon="category" v-for="option in domainOptions" :key="option.value" :id="`grant-domains-${option.value}`" v-model="domains" :value="option.value" :label="option.label" />
        </FormField>
      </FormGroup>
      <UiRegion class="ui-editor-actions">
        <UiButton icon="save" type="submit" aria-haspopup="dialog" :disabled="busy">{{ uiText('translations.settings.save_access') }}</UiButton>
      </UiRegion>
      <p v-if="error" role="alert" class="text-sm text-danger">{{ error }}</p>
      <p v-if="saved" role="status">{{ uiText('translations.settings.access_saved') }}</p>
    </UiForm>
  </UiDisclosure>
</template>
