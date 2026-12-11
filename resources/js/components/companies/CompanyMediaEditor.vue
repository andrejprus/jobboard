<script setup>
import { CompanyMediaType } from '@/generated/enums';
import { nextTick, reactive, ref } from 'vue';
import { removeCompanyImage, uploadCompanyImage } from '@/modules/companies/api';
import { useLanguageStore } from '@/stores/language';
import { validationErrors } from '@/components/forms/validationErrors';
import { errorMessage } from '@/localization/apiErrors';
import FormError from '@/components/forms/FormError.vue';
import FormField from '@/components/forms/FormField.vue';
import FormImageUpload from '@/components/forms/FormImageUpload.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiProgress from '@/components/feedback/UiProgress.vue';
import { useUploadProgress } from '@/composables/useUploadProgress';

const props = defineProps({ items: { type: Array, required: true }, companyId: { type: Number, required: true }, disabled: Boolean });
const emit = defineEmits(['add', 'remove']);
const { text: t } = useLanguageStore();
const files = reactive({});
const errors = reactive({});
const active = ref(null);
const removal = ref(null);
const removalError = ref('');
const uploadProgress = useUploadProgress();
const sections = [
    { type: CompanyMediaType.Logo, label: 'company.editor.uploadLogo', limit: 5 },
    { type: CompanyMediaType.Cover, label: 'company.editor.uploadCover', limit: 10 },
    { type: CompanyMediaType.Office, label: 'company.editor.uploadOffice', limit: 5 },
];

async function upload(type) {
    if (active.value || !files[type]) return;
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
    } finally {
        active.value = null;
    }
}

function confirmRemoval(event, item, label, index) {
    event.currentTarget?.focus();
    removalError.value = '';
    removal.value = { item, description: `${t(label)} ${index + 1}` };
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
      <FormField :id="`company-upload-${type}`" :label="t(label)" :error="errors[type]"
        :description="t('company.editor.imageTypes', undefined, { size: limit })">
        <FormImageUpload v-model="files[type]" :disabled="disabled || Boolean(active)" accept="image/jpeg,image/png,image/webp"
          :max-size="limit * 1024 * 1024" />
      </FormField>
      <UiProgress v-if="active === type && uploadProgress.active.value" :value="uploadProgress.percent.value"
        :label="t('common.ui.upload-a-file')" show-value />
      <UiButton variant="secondary" :disabled="disabled || !files[type] || Boolean(active)" @click="upload(type)">
        <template #leading><UiIcon name="upload" /></template>
        {{ t('common.ui.upload-a-file') }}
      </UiButton>
      <ul v-if="items.some((item) => item.type === type)" class="grid gap-3">
        <li v-for="(item, index) in items.filter((entry) => entry.type === type)" :key="item.id" class="grid gap-1">
          <img :src="item.url" :alt="t(label) + ' ' + (index + 1)" class="h-24 max-w-full rounded-lg object-cover">
          <UiButton variant="secondary" :disabled="disabled || Boolean(active)" :loading="active === item.id"
            :loading-label="t('common.ui.loading')" :aria-label="t('common.ui.remove') + ' ' + t(label) + ' ' + (index + 1)"
            @click="confirmRemoval($event, item, label, index)">{{ t('common.ui.remove') }}</UiButton>
        </li>
      </ul>
    </div>
  </div>
  <UiConfirmDialog v-if="removal" open :title="t('employer.ui.delete')" :description="removal.description"
      :confirm-label="t('employer.ui.delete')" :loading="active === removal.item.id" :disabled="disabled" :close-on-confirm="false"
      @cancel="removal = null" @confirm="remove">
    <FormError v-if="removalError" :messages="removalError" />
  </UiConfirmDialog>
</template>
