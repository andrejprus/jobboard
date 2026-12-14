<script setup>
import { useConfirmation } from '@/composables/useConfirmation';
import UiForm from '@/components/forms/UiForm.vue';
import { CompanyDocumentVisibility, CompanyMediaType } from '@/generated/enums';
import { computed, nextTick, reactive, ref, useId } from 'vue';
import { removeCompanyImage, uploadCompanyImage } from '@/modules/companies/api';
import { updateCompanyImageMetadata } from '@/modules/companies/api/mediaMetadata';
import { useLanguageStore } from '@/stores/language';
import { validationErrors } from '@/components/forms/validationErrors';
import { errorMessage } from '@/localization/apiErrors';
import FormError from '@/components/forms/FormError.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import FormField from '@/components/forms/FormField.vue';
import FormImageUpload from '@/components/forms/FormImageUpload.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormNumberInput from '@/components/forms/FormNumberInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiImage from '@/components/data-display/UiImage.vue';
import UiProgress from '@/components/feedback/UiProgress.vue';
import { useUploadProgress } from '@/composables/useUploadProgress';

const formId = useId();
const props = defineProps({
    items: { type: Array, required: true },
    companyId: { type: Number, required: true },
    disabled: Boolean,
    offices: { type: Array, default: () => [] },
    departments: { type: Array, default: () => [] },
});
const emit = defineEmits(['add', 'remove']);
const language = useLanguageStore();
const { text: t } = language;
const files = reactive({});
const { confirmation, runConfirmed } = useConfirmation();
const errors = reactive({});
const active = ref(null);
const removal = ref(null);
const removalError = ref('');
const uploadProgress = useUploadProgress();
const edited = ref(null);
const metadataError = ref('');
const metadataErrors = ref({});
const editLocale = ref('');
const textFields = [
    { field: 'title', max: 160 }, { field: 'description', max: 1500 }, { field: 'caption', max: 240 }, { field: 'alt_text', max: 200 },
];
const editingText = computed(() => editLocale.value
    ? edited.value.translations[editLocale.value] ?? {}
    : edited.value);
const locales = computed(() => [
    { value: '', label: t('company.media.base_language') },
    ...language.languages.map((record) => ({ value: record.code, label: record.native_name || record.name || record.code })),
]);
const visibilityOptions = computed(() => [CompanyDocumentVisibility.Public, CompanyDocumentVisibility.Private].map((value) => ({
    value, label: t(`enums.company_document_visibility.${value}.label`),
})));
const relationOptions = (items) => items.map((item) => ({ value: item.id, label: item.name }));
const sections = [
    { type: CompanyMediaType.Logo, label: 'company.editor.uploadLogo', limit: 5 },
    { type: CompanyMediaType.Cover, label: 'company.editor.uploadCover', limit: 10 },
    { type: CompanyMediaType.Office, label: 'company.editor.uploadOffice', limit: 5 },
    { type: CompanyMediaType.Team, label: 'company.media.uploadTeam', limit: 5 },
    { type: CompanyMediaType.Workplace, label: 'company.media.uploadWorkplace', limit: 5 },
    { type: CompanyMediaType.Equipment, label: 'company.media.uploadEquipment', limit: 5 },
    { type: CompanyMediaType.Production, label: 'company.media.uploadProduction', limit: 5 },
    { type: CompanyMediaType.Event, label: 'company.media.uploadEvent', limit: 5 },
    { type: CompanyMediaType.Product, label: 'company.media.uploadProduct', limit: 5 },
];

function editMetadata(item) {
    edited.value = {
        ...item,
        visibility: item.visibility ?? CompanyDocumentVisibility.Public,
        sort_order: item.sort_order ?? 0,
        translations: Object.fromEntries(Object.entries(item.translations ?? {}).map(([code, values]) => [code, { ...values }])),
    };
    editLocale.value = '';
    metadataError.value = '';
    metadataErrors.value = {};
}

function changeText(field, value) {
    if (!editLocale.value) {
        edited.value[field] = value;
        return;
    }
    const translation = edited.value.translations[editLocale.value] ??= {};
    translation[field] = value;
}

function sourceError(field) {
    return metadataErrors.value[editLocale.value ? `translations.${editLocale.value}.${field}` : field];
}

function images(type) {
    return props.items.filter((item) => item.type === type).toSorted((left, right) => (left.sort_order ?? 0) - (right.sort_order ?? 0));
}

function numeric(value) {
    return value == null || value === '' ? null : Number(value);
}

async function saveMetadata() {
    if (!edited.value || active.value || props.disabled) return;
    const { id, visibility, focal_x, focal_y, sort_order, location_id, department_id, translations } = edited.value;
    const activeLocales = new Set(language.languages.map(({ code }) => code));
    active.value = id;
    metadataError.value = '';
    metadataErrors.value = {};
    try {
        const { data } = await updateCompanyImageMetadata(id, {
            ...Object.fromEntries(textFields.map(({ field }) => [field, edited.value[field] ?? null])),
            visibility, focal_x: numeric(focal_x), focal_y: numeric(focal_y), sort_order: numeric(sort_order) ?? 0,
            location_id: numeric(location_id), department_id: numeric(department_id),
            translations: Object.fromEntries(Object.entries(translations).filter(([code]) => activeLocales.has(code))),
        }, { params: { company_id: props.companyId } });
        emit('add', data);
        edited.value = null;
    } catch (failure) {
        metadataErrors.value = validationErrors(failure);
        metadataError.value = errorMessage(failure, t('errors.actionFailed'));
    } finally {
        active.value = null;
    }
}

async function selectImage(type, label) {
    if (![CompanyMediaType.Logo, CompanyMediaType.Cover].includes(type) || !images(type).length) return upload(type);
    const file = files[type];
    const existing = images(type)[0];
    const company = props.companyId;
    await nextTick();
    const accepted = await runConfirmed(() => ({
        title: t(label), confirmLabel: t('components.inputActions.replace'), confirmIcon: 'refresh',
        description: [file.name, t('confirmation.hiring.replaceImage')].join(' · '),
        disabled: props.disabled || props.companyId !== company || existing.id !== images(type)[0]?.id,
    }), () => upload(type));
    if (!accepted && files[type] === file) files[type] = null;
}

async function upload(type) {
    if (active.value || !files[type] || props.disabled) return false;
    active.value = type;
    errors[type] = '';
    try {
        const payload = new FormData();
        payload.set('type', type);
        payload.set('image', files[type]);
        const { data } = await uploadProgress.send((onUploadProgress) =>
            uploadCompanyImage(payload, { params: { company_id: props.companyId }, onUploadProgress }));
        emit('add', data);
        files[type] = null;
    } catch (failure) {
        errors[type] = validationErrors(failure).image ?? errorMessage(failure, t('errors.actionFailed'));
        return Array.isArray(errors[type]) ? errors[type].join(' ') : errors[type];
    } finally {
        active.value = null;
    }
}

function confirmRemoval(event, item, label, index) {
    event.currentTarget?.focus();
    removalError.value = '';
    removal.value = { item, label, index };
}

async function remove() {
    if (active.value || !removal.value || props.disabled) return;
    const { item } = removal.value;
    active.value = item.id;
    removalError.value = '';
    try {
        await removeCompanyImage(item.id, { params: { company_id: props.companyId } });
        emit('remove', item);
        removal.value = null;
    } catch (failure) {
        removalError.value = errorMessage(failure, t('errors.actionFailed'));
    } finally {
        active.value = null;
    }
    if (!removal.value) {
        await nextTick();
        document.getElementById(`company-upload-${item.type}`)?.focus();
    }
}
</script>

<template>
  <div class="grid gap-4 lg:grid-cols-3">
    <div v-for="{ type, label, limit } in sections" :key="type" class="min-w-0 space-y-3">
      <FormField icon="file" :id="`company-upload-${type}`" :label="t(label)" :error="errors[type]"
        :description="t('company.editor.imageTypes', undefined, { size: limit })">
        <FormImageUpload v-model="files[type]" :disabled="disabled || Boolean(active)" accept="image/jpeg,image/png,image/webp"
          :max-size="limit * 1024 * 1024" @ready="selectImage(type, label)" />
      </FormField>
      <UiProgress v-if="active === type && uploadProgress.active.value" :value="uploadProgress.percent.value"
        :label="t('common.ui.upload-a-file')" show-value />
      <ul v-if="items.some((item) => item.type === type)" class="grid gap-3">
        <li v-for="(item, index) in images(type)" :key="item.id" class="grid gap-1">
          <UiImage :src="item.url" :alt="item.alt_text || item.title || t(label) + ' ' + (index + 1)"
            :aspect-ratio="type === CompanyMediaType.Logo ? '1/1' : '16/9'" :fit="type === CompanyMediaType.Logo ? 'contain' : 'cover'"
            :focal-x="item.focal_x ?? undefined" :focal-y="item.focal_y ?? undefined"
            class="max-w-full" :class="type === CompanyMediaType.Logo ? 'w-24' : 'w-40'" />
          <p v-if="item.title" class="wrap-anywhere text-sm font-medium">{{ item.title }}</p>
          <div class="ui-wrap">
            <UiButton variant="secondary" icon="edit" :disabled="disabled || Boolean(active)" @click="editMetadata(item)">
              {{ t('company.media.edit') }}
            </UiButton>
            <UiButton icon="delete" variant="secondary" :disabled="disabled || Boolean(active)" :loading="active === item.id && Boolean(removal)"
              :loading-label="t('common.ui.loading')" :aria-label="t('common.ui.remove') + ' ' + t(label) + ' ' + (index + 1)"
              aria-haspopup="dialog" @click="confirmRemoval($event, item, label, index)">{{ t('common.ui.remove') }}</UiButton>
          </div>
        </li>
      </ul>
    </div>
  </div>
  <UiModal v-if="edited" open scrollable editor-icon="lucide:image" :title="t('company.media.edit')" size="lg" :busy="Boolean(active)" @update:open="!active && (edited = null)">
    <UiForm :id="formId" validation-route="audience.employer.company.media.update" :validation-values="edited" class="ui-editor-grid" @submit.stop="saveMetadata">
      <FormErrorSummary :errors="metadataErrors" class="ui-editor-wide" />
      <FormField icon="languages" id="media-metadata-locale" :label="t('company.media.translation_language')" class="ui-editor-wide">
        <FormSelect searchable v-model="editLocale" :options="locales" :clearable="false" :disabled="Boolean(active)" />
      </FormField>
      <FormField :name="editLocale ? `translations.${editLocale}.${field}` : field" icon="document" v-for="{ field, max } in textFields" :key="field" :id="`media-metadata-${field}`"
        :label="t(`company.media.${field}`)" :error="sourceError(field)" :class="{ 'ui-editor-wide': field === 'description' }">
        <FormTextarea v-if="field === 'description'" :model-value="editingText[field] ?? ''" :maxlength="max" :disabled="Boolean(active)"
          @update:model-value="changeText(field, $event)" />
        <FormInput v-else :model-value="editingText[field] ?? ''" :maxlength="max" :disabled="Boolean(active)"
          @update:model-value="changeText(field, $event)" />
      </FormField>
      <template v-if="!editLocale">
        <FormField name="visibility" icon="view" id="media-metadata-visibility" :label="t('company.media.visibility')" :error="metadataErrors.visibility">
          <FormSelect v-model="edited.visibility" :options="visibilityOptions" :clearable="false"
            :disabled="edited.type === CompanyMediaType.Logo || Boolean(active)" />
        </FormField>
        <FormField name="sort_order" icon="sort" id="media-metadata-order" :label="t('company.media.sort_order')" :error="metadataErrors.sort_order">
          <FormNumberInput v-model="edited.sort_order" min="0" max="10000" step="1" :disabled="Boolean(active)" />
        </FormField>
        <FormField :name="field" icon="statistics" v-for="field in ['focal_x', 'focal_y']" :key="field" :id="`media-metadata-${field}`"
          :label="t(`company.media.${field}`)" :error="metadataErrors[field]">
          <FormNumberInput v-model="edited[field]" min="0" max="100" step="0.1" :disabled="Boolean(active)" />
        </FormField>
        <FormField name="location_id" icon="location" v-if="offices.length" id="media-metadata-location" :label="t('company.media.location_id')" :error="metadataErrors.location_id">
          <FormSelect searchable v-model="edited.location_id" :options="relationOptions(offices)" :placeholder="t('candidate.ui.choose')" :empty-value="null" :disabled="Boolean(active)" />
        </FormField>
        <FormField name="department_id" icon="candidates" v-if="departments.length" id="media-metadata-department" :label="t('company.media.department_id')" :error="metadataErrors.department_id">
          <FormSelect searchable v-model="edited.department_id" :options="relationOptions(departments)" :placeholder="t('candidate.ui.choose')" :empty-value="null" :disabled="Boolean(active)" />
        </FormField>
      </template>
      <FormError v-if="metadataError" :messages="metadataError" class="ui-editor-wide" />
    </UiForm>
    <template #footer>
      <UiButton icon="close" variant="secondary" :disabled="Boolean(active)" @click="edited = null">{{ t('editor.cancel') }}</UiButton>
      <UiButton type="submit" :form="formId" icon="save" :loading="Boolean(active)">{{ t('company.media.save') }}</UiButton>
    </template>
  </UiModal>
  <UiConfirmDialog v-bind="confirmation" />
  <UiConfirmDialog v-if="removal" open :title="t('employer.ui.delete')" confirm-icon="delete"
      :description="[t(removal.label) + ' ' + (removal.index + 1), removal.item.title || removal.item.alt_text].filter(Boolean).join(' · ')"
      :confirm-label="t('employer.ui.delete')" :loading="active === removal.item.id" :disabled="disabled" :close-on-confirm="false"
      @cancel="removal = null" @confirm="remove" :error="removalError" />
</template>
