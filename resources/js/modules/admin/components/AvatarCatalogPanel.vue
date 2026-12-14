<script setup>
import UiForm from '@/components/forms/UiForm.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import { nextTick, onMounted, ref, useTemplateRef } from 'vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import { FormField, FormImageUpload, FormSearchInput, FormSelect } from '@/components/forms';
import { validationErrors } from '@/components/forms/validationErrors';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { errorMessage } from '@/localization/apiErrors';
import { formatNumber } from '@/localization/format';
import AvatarMediaResults from '@/modules/avatars/components/AvatarMediaResults.vue';
import { useLanguageStore } from '@/stores/language';
import { deleteUploadedAvatar, listAvatars, uploadAvatarImage } from '../api/avatar-media';
import { useAdminQuery } from '../composables/useAdminQuery';

const { text: t } = useLanguageStore();
const search = ref('');
const appliedSearch = ref('');
const usage = ref('');
const page = ref(1);
const preview = ref(null);
const previewFailed = ref(false);
const uploadOpen = ref(false);
const image = ref(null);
const deleting = ref(null);
const removalError = ref('');
const removing = ref(false);
const removed = ref(false);
const uploadTrigger = useTemplateRef('uploadTrigger');
const uploadForm = useTemplateRef('uploadForm');
const uploading = ref(false);
const uploadError = ref('');
const imageError = ref([]);
const saved = ref(false);
const assets = useAdminQuery((signal) => listAvatars({
    signal,
    params: { page: page.value, q: appliedSearch.value || undefined, usage: usage.value || undefined },
}));

function showPage(next) {
    page.value = next;
    return assets.load();
}

function applyFilters() {
    appliedSearch.value = search.value.trim();
    return showPage(1);
}

function showPreview(asset) {
    previewFailed.value = false;
    preview.value = asset;
}

function startUpload() {
    image.value = null;
    uploadError.value = '';
    imageError.value = [];
    saved.value = false;
    removed.value = false;
    uploadOpen.value = true;
}

async function upload() {
    if (!image.value || uploading.value) return;
    uploading.value = true;
    uploadError.value = '';
    imageError.value = [];

    try {
        await uploadAvatarImage(image.value);
        uploadOpen.value = false;
        saved.value = true;
        await assets.load();
    } catch (failure) {
        imageError.value = validationErrors(failure).image ?? [];
        if (!imageError.value.length) uploadError.value = errorMessage(failure);
    } finally {
        uploading.value = false;
    }
}

async function submitImage() {
    imageError.value = [];
    uploadError.value = '';
    await nextTick();
    uploadForm.value?.$el.requestSubmit();
}

async function remove() {
    if (!deleting.value || removing.value) return;
    removing.value = true;
    removalError.value = '';
    try {
        await deleteUploadedAvatar(deleting.value.id);
        deleting.value = null;
        removed.value = true;
        saved.value = false;
        if (assets.data.value?.length === 1 && page.value > 1) page.value -= 1;
        await assets.load();
        await nextTick();
        uploadTrigger.value?.$el.focus();
    } catch (failure) {
        removalError.value = errorMessage(failure);
    } finally {
        removing.value = false;
    }
}

onMounted(assets.load);
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <UiForm validation-route="audience.admin.avatar-media.index" class="flex min-w-0 flex-wrap items-start gap-3" @submit="applyFilters">
        <FormField name="q" icon="photo" class="min-w-0 flex-1 basis-56" :label="t('admin.avatar-media.search-images')">
          <FormSearchActions>
            <FormSearchInput v-model="search" maxlength="120" />
            <template #actions>
              <UiButton icon="search" type="submit" variant="secondary">{{ t('common.ui.search') }}</UiButton>
            </template>
          </FormSearchActions>
        </FormField>
        <FormField name="usage" icon="photo" class="min-w-0 flex-1 basis-36" :label="t('admin.avatar-media.usage')">
          <FormSelect v-model="usage" @change="applyFilters">
            <template #options>
              <option value="">{{ t('admin.avatar-media.all-images') }}</option>
              <option value="used">{{ t('admin.avatar-media.used') }}</option>
              <option value="unused">{{ t('admin.avatar-media.unused') }}</option>
            </template>
          </FormSelect>
        </FormField>
      </UiForm>
      <UiButton ref="uploadTrigger" :disabled="uploading" @click="startUpload">
        <template #leading><UiIcon name="upload" size="button" /></template>
        {{ t('admin.avatar-media.upload') }}
      </UiButton>
    </div>
    <UiAlert v-if="saved" variant="success" :message="t('admin.avatar-media.upload-success')" announce dismissible @dismiss="saved = false" />
    <UiAlert v-if="removed" variant="success" :message="t('media.removed')" announce dismissible @dismiss="removed = false" />
    <AvatarMediaResults :loading="assets.loading.value" :empty="!assets.data.value?.length"
      :empty-message="t('admin.avatar-media.empty-catalog')" :error="assets.error.value" :error-state="assets.errorState.value"
      :page="assets.meta.value?.current_page" :last-page="assets.meta.value?.last_page"
      @retry="assets.load" @page="showPage">
      <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5" :aria-label="t('admin.avatar-media.catalog')">
        <li v-for="asset in assets.data.value" :key="asset.id"
          class="flex min-w-0 flex-col items-center gap-2 rounded-lg border border-control bg-surface p-3 text-center">
          <UiAvatar :name="asset.name" :src="asset.preview_url" :size="64" decorative />
          <p class="max-w-full wrap-anywhere text-sm font-semibold text-strong">{{ asset.name }}</p>
          <p class="max-w-full wrap-anywhere text-xs text-secondary">
            {{ asset.source === 'uploaded' ? t('admin.avatar-media.source-uploaded') : t('admin.avatar-media.source-tabler') }}
            <span aria-hidden="true"> · </span>
            {{ formatNumber(asset.width) }} × {{ formatNumber(asset.height) }}
          </p>
          <UiBadge v-if="!asset.assignable">{{ t('admin.avatar-media.unassignable') }}</UiBadge>
          <p class="mt-auto max-w-full wrap-anywhere text-xs text-secondary">
            {{ t('admin.avatar-media.assignment-count') }} {{ formatNumber(asset.assignments_count ?? 0) }}
          </p>
          <UiButton icon="view" size="sm" variant="secondary" :aria-label="`${t('common.ui.preview')} · ${asset.name}`"
            @click="showPreview(asset)">{{ t('common.ui.preview') }}</UiButton>
          <UiButton v-if="asset.source === 'uploaded' && asset.assignments_count === 0" icon="delete" size="sm" aria-haspopup="dialog" variant="ghost"
            :aria-label="t('media.delete') + ' ' + asset.name"
            @click="removalError = ''; deleting = asset">{{ t('media.delete') }}</UiButton>
        </li>
      </ul>
    </AvatarMediaResults>

    <UiModal scrollable editor-icon="photo" :open="preview !== null" :title="preview?.name" @close="preview = null">
      <div v-if="preview" class="space-y-3">
        <UiAlert v-if="previewFailed" variant="warning" :message="t('errors.genericFailure')" announce />
        <img v-else :src="`${preview.preview_url}?w=256`" :alt="preview.name" class="mx-auto max-h-64 max-w-full rounded-lg object-contain"
          @error="previewFailed = true">
      </div>
    </UiModal>

    <UiConfirmDialog :open="deleting !== null" :title="t('media.delete')" :description="deleting?.name"
      confirm-icon="delete" :confirm-label="t('media.delete')" :loading="removing" :close-on-confirm="false"
      @update:open="deleting = null" @confirm="remove">
      <UiAlert v-if="removalError" variant="danger" :message="removalError" announce />
    </UiConfirmDialog>
    <UiModal scrollable editor-icon="upload" :open="uploadOpen" :title="t('admin.avatar-media.upload')" :busy="uploading" @close="uploadOpen = false">
      <UiForm ref="uploadForm" validation-route="audience.admin.avatar-media.store" :validation-values="{ image }" class="ui-editor-form" @submit="upload">
        <UiAlert v-if="uploadError" variant="danger" :message="uploadError" announce />
        <FormField name="image" icon="photo" :label="t('admin.avatar-media.image-file')" :description="t('admin.avatar-media.image-help')"
          :error="imageError" :disabled="uploading" required>
          <FormImageUpload v-model="image" data-autofocus accept=".jpg,.jpeg,.png,.webp" :max-size="5 * 1024 * 1024"
            @ready="submitImage" />
        </FormField>
        <UiButton v-if="uploadError && image" icon="refresh" type="submit" :loading="uploading">{{ t('common.retry') }}</UiButton>
      </UiForm>
      <template #footer>
        <UiButton icon="close" variant="secondary" :disabled="uploading" @click="uploadOpen = false">{{ t('editor.cancel') }}</UiButton>
      </template>
    </UiModal>
  </div>
</template>
