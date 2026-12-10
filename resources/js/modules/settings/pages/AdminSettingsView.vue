<script setup>
import UiButton from '@/components/ui/UiButton.vue';
import FormError from '@/components/forms/FormError.vue';
import { useFieldValidation, validationErrors } from '@/components/forms/validationErrors';
import { loadPlatformSettings, savePlatformSettings } from '@/modules/settings/api';
import { useLanguageStore } from '@/stores/language';
import { onMounted, reactive, ref } from 'vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import SettingsSection from '@/modules/settings/components/SettingsSection.vue';
import { errorMessage } from '@/localization/apiErrors';
import { useCopy } from '../../../localization/cabinets/admin';

const copy = useCopy();
const values = reactive({ registration_enabled: true, maintenance_banner: '', max_active_jobs_per_employer: 0 });
const loading = ref(true);
const loaded = ref(false);
const error = ref('');
const saved = ref(false);
const errors = ref({});
const validation = useFieldValidation(errors);
const busy = ref(false);

async function load() {
    loading.value = true;
    error.value = '';
    try {
        Object.assign(values, (await loadPlatformSettings()).data);
        loaded.value = true;
    } catch (failure) {
        error.value = errorMessage(failure);
    } finally {
        loading.value = false;
    }
}

async function save() {
    busy.value = true;
    saved.value = false;
    error.value = '';
    errors.value = {};
    try {
        Object.assign(values, (await savePlatformSettings(values)).data);
        saved.value = true;
    } catch (failure) {
        errors.value = validationErrors(failure);
        error.value = errorMessage(failure);
    } finally {
        busy.value = false;
    }
}

onMounted(load);

const { text: uiText } = useLanguageStore();
</script>

<template>
  <section class="max-w-4xl space-y-5">
    <PageHeader :title="copy.pages.settings.title" :description="copy.pages.settings.description" />
    <StateBlock v-if="loading" state="loading" />
    <StateBlock v-else-if="error && !loaded" state="error" :message="error" :action-label="uiText('admin.ui.reload-settings')" @action="load" />
    <form v-else class="space-y-5" @submit.prevent="save">
      <SettingsSection :title="uiText('admin.ui.platform-settings')">
        <div class="space-y-4 text-sm">
          <label class="flex items-center gap-2 font-medium"><input v-model="values.registration_enabled" v-bind="validation.attrs('registration_enabled')" type="checkbox" class="rounded" />{{ uiText('admin.ui.allow-new-registrations') }}</label>
          <FormError :id="validation.id('registration_enabled')" :messages="validation.messages('registration_enabled')" />
          <label class="block font-medium">{{ uiText('admin.ui.maintenance-banner') }}
            <textarea v-model.trim="values.maintenance_banner" v-bind="validation.attrs('maintenance_banner')" maxlength="500" rows="3" class="form-control mt-1" />
          </label>
          <FormError :id="validation.id('maintenance_banner')" :messages="validation.messages('maintenance_banner')" />
          <label class="block font-medium">{{ uiText('admin.settings.vacancyLimit') }}
            <input v-model.number="values.max_active_jobs_per_employer" v-bind="validation.attrs('max_active_jobs_per_employer')" required type="number" min="0" max="10000" class="form-control mt-1" />
            <span class="mt-1 block font-normal text-secondary">{{ uiText('admin.settings.unlimitedLimit') }}</span>
          </label>
          <FormError :id="validation.id('max_active_jobs_per_employer')" :messages="validation.messages('max_active_jobs_per_employer')" />
        </div>
      </SettingsSection>
      <UiButton :disabled="busy" type="submit">{{ uiText('common.ui.save-settings') }}</UiButton>
      <p v-if="error" role="alert" class="text-sm text-danger">{{ error }}</p>
      <p v-if="saved" role="status" class="text-sm text-success">{{ uiText('admin.ui.settings-saved') }}</p>
    </form>
  </section>
</template>
