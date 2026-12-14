<script setup lang="ts">
import UiForm from '@/components/forms/UiForm.vue';
import { computed, onMounted, onScopeDispose, ref } from 'vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import { validationErrors } from '@/components/forms/validationErrors';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import { providerSettingsApi, type ProviderSettings } from './provider-settings';

const emit = defineEmits<{ close: []; updated: [] }>();
const { text: t } = useLanguageStore();
const settings = ref<ProviderSettings | null>(null);
const loading = ref(true);
const busy = ref(false);
const failure = ref('');
const notice = ref('');
const errors = ref<Record<string, string[]>>({});
const enabled = ref(false);
const password = ref('');
const confirmation = ref<'remove' | 'restore' | null>(null);
const cancellation = new AbortController();

const changes = computed(() => password.value !== '' || enabled.value !== settings.value?.enabled);
const allowSave = computed(() => settings.value?.storage_ready && changes.value && !busy.value);
const sourceLabel = computed(() => {
    if (!settings.value?.configured) return t('admin.translations.providerNoCredential');
    return t(settings.value.uses_environment ? 'admin.translations.providerEnvironment' : 'admin.translations.providerStored');
});

function apply(value: ProviderSettings) {
    settings.value = value;
    enabled.value = value.enabled;
}

async function load() {
    loading.value = true;
    failure.value = '';
    try {
        const { data } = await providerSettingsApi.get(cancellation.signal);
        if (!cancellation.signal.aborted) apply(data);
    } catch (error) {
        if (!cancellation.signal.aborted) failure.value = errorMessage(error, t('admin.translations.providerUnavailable'));
    } finally {
        loading.value = false;
    }
}

async function update(operation: () => Promise<{ data: ProviderSettings }>) {
    if (busy.value || !settings.value?.storage_ready) return;
    busy.value = true;
    failure.value = '';
    notice.value = '';
    errors.value = {};
    password.value = '';
    try {
        const { data } = await operation();
        if (cancellation.signal.aborted) return;
        apply(data);
        confirmation.value = null;
        notice.value = t('admin.translations.providerSaved');
        emit('updated');
    } catch (error) {
        if (!cancellation.signal.aborted) {
            errors.value = validationErrors(error);
            failure.value = errorMessage(error, t('admin.translations.providerUnavailable'));
        }
    } finally {
        busy.value = false;
    }
}

function save() {
    if (!allowSave.value) return;
    const key = password.value;
    return update(() => providerSettingsApi.update({ enabled: enabled.value, ...(key && { password: key }) }, cancellation.signal));
}

function applyConfirmation() {
    if (confirmation.value === null) return;
    const operation = confirmation.value === 'remove' ? providerSettingsApi.remove : providerSettingsApi.restoreEnvironment;
    return update(() => operation(cancellation.signal));
}

onMounted(load);
onScopeDispose(() => cancellation.abort());
</script>

<template>
  <UiModal open scrollable editor-icon="integrations" size="md" :busy="busy" :title="t('admin.translations.providerSettings')"
    :description="t('admin.translations.providerIntro')" @close="$emit('close')">
    <div id="translation-provider-settings" class="min-w-0 space-y-4">
      <StateBlock v-if="loading" state="loading" />
      <StateBlock v-else-if="!settings" state="error" :message="failure" :action-label="t('common.retry')" @action="load" />
      <template v-else>
        <div class="ui-cluster">
          <UiBadge :variant="settings.enabled ? 'success' : 'neutral'">
            {{ t(settings.enabled ? 'admin.ui.enabled' : 'admin.ui.disabled') }}
          </UiBadge>
          <p class="min-w-0 wrap-anywhere text-sm text-secondary">{{ sourceLabel }}</p>
        </div>
        <UiAlert v-if="!settings.storage_ready" variant="warning" :message="t('admin.translations.providerUnavailable')" />
        <UiAlert v-if="failure" variant="danger" :message="failure" announce />
        <UiAlert v-if="notice" variant="success" :message="notice" announce />
        <UiForm validation-route="audience.admin.translation-workspace.provider-settings.deepl.update" v-if="settings.storage_ready" id="translation-provider-form" class="ui-editor-form" @submit="save">
          <FormErrorSummary :errors="errors" focus-on-error />
          <FormCheckbox icon="languages" id="translation-provider-enabled" v-model="enabled" :disabled="busy" :label="t('admin.translations.providerEnable')" />
          <FormField id="translation-provider-key" name="password" :disabled="busy" :error="errors.password"
            :label="t('admin.translations.providerKey')" :description="settings.configured ? t('admin.translations.providerKeyHelp') : ''">
            <FormInput v-model="password" type="password" autocomplete="new-password" autocapitalize="none" :spellcheck="false" dir="ltr" maxlength="512" />
          </FormField>
          <div v-if="settings.managed" class="flex flex-wrap items-center gap-2 border-t border-subtle pt-4">
            <UiButton icon="delete" v-if="settings.has_stored_key" variant="secondary" :disabled="busy" aria-haspopup="dialog" @click="failure = ''; confirmation = 'remove'">
              {{ t('admin.translations.providerRemove') }}
            </UiButton>
            <UiButton icon="restore" variant="secondary" :disabled="busy" aria-haspopup="dialog" @click="failure = ''; confirmation = 'restore'">
              {{ t('admin.translations.providerRestore') }}
            </UiButton>
          </div>
        </UiForm>
      </template>
    </div>
    <template #footer>
      <UiButton icon="close" variant="secondary" :disabled="busy" @click="$emit('close')">{{ t('components.dialog.close') }}</UiButton>
      <UiButton icon="save" v-if="settings?.storage_ready" type="submit" form="translation-provider-form" :loading="busy" :disabled="!allowSave">
        {{ t('common.ui.save-settings') }}
      </UiButton>
    </template>
  </UiModal>
  <UiConfirmDialog v-if="confirmation" open :loading="busy" :close-on-confirm="false"
    :title="t(confirmation === 'remove' ? 'admin.translations.providerRemove' : 'admin.translations.providerRestore')"
    :description="t(confirmation === 'remove' ? 'admin.translations.providerRemoveDescription' : 'admin.translations.providerRestoreDescription')"
    :error="failure" :confirm-icon="confirmation === 'remove' ? 'delete' : 'restore'" @confirm="applyConfirmation" @cancel="confirmation = null" />
</template>
