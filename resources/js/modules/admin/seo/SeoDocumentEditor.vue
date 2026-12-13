<script setup>
import UiForm from '@/components/forms/UiForm.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { fieldIcon } from '@/components/forms/fieldIcons';
import { computed, reactive, ref } from 'vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import { FormCheckbox, FormField, FormInput, FormSelect, FormTextarea } from '@/components/forms';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import { validationErrors } from '@/components/forms/validationErrors';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import { deleteSeo, previewSeo, publishLanding, saveSeo } from './api';
import { fields, metadataText } from './fields';

const props = defineProps({
    section: { type: String, required: true },
    document: { type: Object, required: true },
});
const emit = defineEmits(['close', 'changed']);
const language = useLanguageStore();
const { text: t } = language;
const context = reactive({ title: '', description: '', location: '', company: '', category: '', site_name: '' });
const templateContext = ['title', 'site_name', 'location', 'company', 'category', 'description'];
const current = ref(props.document);
const form = reactive({});
const error = ref('');
const errors = ref({});
const preview = ref(null);
const saved = ref(false);
const pending = ref('');
const confirmation = ref('');
const availableLanguages = computed(() => language.languages.map((locale) => ({
    value: locale.code, label: locale.native_name || locale.name || locale.code,
})));
const controls = computed(() => fields[props.section]);
const isLanding = computed(() => props.section === 'landings');
const changed = computed(() => controls.value.some((field) => form[field.key] !== initialValue(field)));
const previewFields = computed(() => preview.value && [
    'site_name', 'title_suffix', ...metadataText, 'slug', 'summary', 'body', 'search_path', 'source_path', 'target_path', 'status',
].filter((key) => preview.value[key] != null && preview.value[key] !== ''));

function initialValue(field) {
    return current.value[field.key] ?? field.initial ?? (field.key === 'locale' ? language.current : '');
}

for (const field of controls.value) form[field.key] = initialValue(field);

function label(field) {
    return t(`seo_admin.fields.${field}`, field.replaceAll('_', ' '));
}

function options(field) {
    if (field.key === 'locale') return availableLanguages.value;
    return (field.options ?? []).map((value) => ({
        value,
        label: field.key === 'type' ? t(`seo_admin.types.${value}`, value)
            : field.key === 'status' ? t(`enums.seo_redirect_status.${value}.label`, String(value)) : String(value),
    }));
}

function description(field) {
    return field.key === 'search_path' ? t('seo_admin.search_help') : undefined;
}

function actionLabel(operation) {
    return t(`seo_admin.actions.${operation}`);
}

function payload() {
    return { ...form, ...(current.value.id ? { version: current.value.version } : {}) };
}

async function perform(operation, request) {
    pending.value = operation;
    error.value = '';
    errors.value = {};
    try {
        await request();
    } catch (failure) {
        errors.value = validationErrors(failure);
        error.value = errorMessage(failure);
    } finally {
        pending.value = '';
    }
}

function save() {
    saved.value = false;
    return perform('save', async () => {
        current.value = await saveSeo(props.section, payload(), current.value.id);
        for (const field of controls.value) form[field.key] = initialValue(field);
        saved.value = true;
        emit('changed');
    });
}

function generatePreview() {
    preview.value = null;
    return perform('preview', async () => {
        const values = props.section === 'templates' ? { ...payload(), context } : payload();
        preview.value = await previewSeo(props.section, values);
    });
}

function confirmAction() {
    const operation = confirmation.value;
    confirmation.value = '';
    return perform(operation, async () => {
        const { id, version } = current.value;
        if (operation === 'delete') {
            await deleteSeo(props.section, id, version);
            emit('changed');
            emit('close');
            return;
        }
        current.value = await publishLanding(id, version, operation === 'publish');
        emit('changed');
    });
}
</script>

<template>
  <UiModal open size="xl" :title="t(`seo_admin.sections.${section}`)" :busy="!!pending" :close-on-backdrop="false" @close="emit('close')">
    <UiForm :validation-route="current.id ? 'audience.admin.seo.update' : 'audience.admin.seo.store'" :validation-values="form" :validation-route-params="{ section }" id="seo-document-form" class="space-y-4" @submit="save">
      <UiAlert v-if="error" variant="danger" :message="error" announce />
      <FormErrorSummary :errors="errors" focus-on-error />
      <UiAlert v-if="saved" variant="success" :message="t('seo_admin.saved')" announce />
      <UiAlert v-if="isLanding && current.published_at && !current.approved" :message="t('seo_admin.published_version_retained')" />
      <p v-if="section === 'templates'" class="text-sm text-secondary">{{ t('seo_admin.template_help') }}</p>
      <div class="grid min-w-0 gap-4 sm:grid-cols-2">
        <FormField v-for="field in controls" :key="field.key" :name="field.key" :description="description(field)"
          :label="field.kind === 'flag' ? undefined : label(field.key)" :required="field.required" :disabled="!!pending"
          :error="errors[field.key]" :class="{ 'sm:col-span-2': field.kind === 'textarea' }">
          <FormCheckbox :icon="fieldIcon(field.key)" v-if="field.kind === 'flag'" v-model="form[field.key]" :label="label(field.key)" />
          <FormSelect v-else-if="field.options || field.key === 'locale'" v-model="form[field.key]" :options="options(field)" :flag-kind="field.key === 'locale' ? 'language' : undefined"
            :placeholder="!field.required ? t('seo_admin.default_value') : undefined" />
          <FormTextarea v-else-if="field.kind === 'textarea'" v-model="form[field.key]" :maxlength="field.max" :rows="field.key === 'body' ? 6 : 3" />
          <FormInput v-else v-model="form[field.key]" :maxlength="field.max" />
        </FormField>
      </div>
      <details v-if="section === 'templates'" class="rounded-lg border border-subtle bg-surface-muted p-3">
        <summary class="cursor-pointer font-semibold">{{ t('seo_admin.preview_context') }}</summary>
        <div class="mt-3 grid gap-3 sm:grid-cols-2">
          <FormField :icon="fieldIcon(key)" v-for="key in templateContext" :name="`context.${key}`" :key="key" :label="label(key)" :disabled="!!pending" :error="errors[`context.${key}`]">
            <FormInput v-model="context[key]" maxlength="400" />
          </FormField>
        </div>
      </details>
      <section v-if="preview" class="space-y-2 rounded-lg border border-subtle bg-surface-muted p-4" aria-live="polite">
        <UiHeading as="h3" class="font-semibold">{{ t('common.ui.preview') }}</UiHeading>
        <dl v-if="previewFields.length" class="grid gap-3 sm:grid-cols-2">
          <div v-for="key in previewFields" :key="key" class="min-w-0">
            <dt class="text-sm text-secondary"><UiIcon :name="fieldIcon(key)" class="me-1" decorative /> {{ label(key) }}</dt>
            <dd class="whitespace-pre-wrap wrap-anywhere">{{ preview[key] }}</dd>
          </div>
        </dl>
        <p v-else class="text-sm text-secondary">{{ t('seo_admin.preview_empty') }}</p>
      </section>
    </UiForm>
    <template #footer>
      <UiButton icon="delete" v-if="current.id" variant="ghost" :disabled="!!pending" @click="confirmation = 'delete'">{{ actionLabel('delete') }}</UiButton>
      <UiButton icon="archive" v-if="isLanding && current.published_at" variant="secondary" :disabled="!!pending" @click="confirmation = 'unpublish'">
        {{ actionLabel('unpublish') }}
      </UiButton>
      <UiButton icon="send" v-if="isLanding && current.id && !current.approved" variant="secondary" :disabled="changed || !!pending"
        @click="confirmation = 'publish'">{{ actionLabel('publish') }}</UiButton>
      <UiButton icon="view" variant="secondary" :loading="pending === 'preview'" :disabled="!!pending" @click="generatePreview">{{ t('common.ui.preview') }}</UiButton>
      <UiButton icon="close" variant="secondary" :disabled="!!pending" @click="emit('close')">{{ t('common.ui.close') }}</UiButton>
      <UiButton icon="save" type="submit" form="seo-document-form" :loading="pending === 'save'" :disabled="!!pending || (!!current.id && !changed)">
        {{ t('common.ui.save-settings') }}
      </UiButton>
    </template>
  </UiModal>
  <UiConfirmDialog v-if="confirmation" open :title="actionLabel(confirmation)" :description="t(`seo_admin.confirm.${confirmation}`)"
    :variant="confirmation === 'publish' ? 'primary' : 'danger'" :confirm-label="actionLabel(confirmation)"
    @cancel="confirmation = ''" @confirm="confirmAction" />
</template>
