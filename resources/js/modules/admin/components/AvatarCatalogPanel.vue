<script setup>
import { onMounted, ref } from 'vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import { FormField, FormFileUpload, FormSearchInput, FormSelect } from '@/components/forms';
import { validationErrors } from '@/components/forms/validationErrors';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { errorMessage } from '@/localization/apiErrors';
import { formatNumber } from '@/localization/format';
import AvatarMediaResults from '@/modules/avatars/components/AvatarMediaResults.vue';
import { useLanguageStore } from '@/stores/language';
import { listAvatars, uploadAvatarImage } from '../api/avatar-media';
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

onMounted(assets.load);
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <form class="flex min-w-0 flex-wrap items-end gap-3" @submit.prevent="applyFilters">
        <FormField class="min-w-0 flex-1 basis-56" :label="t('admin.avatar-media.search-images')">
          <FormSearchInput v-model="search" maxlength="120" />
        </FormField>
        <FormField class="min-w-0 flex-1 basis-36" :label="t('admin.avatar-media.usage')">
          <FormSelect v-model="usage" @change="applyFilters">
            <template #options>
              <option value="">{{ t('admin.avatar-media.all-images') }}</option>
              <option value="used">{{ t('admin.avatar-media.used') }}</option>
              <option value="unused">{{ t('admin.avatar-media.unused') }}</option>
            </template>
          </FormSelect>
        </FormField>
        <UiButton icon="search" type="submit" variant="secondary">{{ t('common.ui.search') }}</UiButton>
      </form>
      <UiButton :disabled="uploading" @click="startUpload">
        <template #leading><UiIcon name="upload" size="button" /></template>
        {{ t('admin.avatar-media.upload') }}
      </UiButton>
    </div>
    <UiAlert v-if="saved" variant="success" :message="t('admin.avatar-media.upload-success')" announce dismissible @dismiss="saved = false" />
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
        </li>
      </ul>
    </AvatarMediaResults>

    <UiModal :open="preview !== null" :title="preview?.name" @close="preview = null">
      <div v-if="preview" class="space-y-3">
        <UiAlert v-if="previewFailed" variant="warning" :message="t('errors.genericFailure')" announce />
        <img v-else :src="`${preview.preview_url}?w=256`" :alt="preview.name" class="mx-auto max-h-64 max-w-full rounded-lg object-contain"
          @error="previewFailed = true">
        <p class="wrap-anywhere text-sm text-secondary">{{ preview.key }}</p>
      </div>
    </UiModal>

    <UiModal :open="uploadOpen" :title="t('admin.avatar-media.upload')" :busy="uploading" @close="uploadOpen = false">
      <form id="avatar-image-upload" class="space-y-3" @submit.prevent="upload">
        <UiAlert v-if="uploadError" variant="danger" :message="uploadError" announce />
        <FormField :label="t('admin.avatar-media.image-file')" :description="t('admin.avatar-media.image-help')"
          :error="imageError" :disabled="uploading" required>
          <FormFileUpload v-model="image" data-autofocus accept=".jpg,.jpeg,.png,.webp" :max-size="5 * 1024 * 1024"
            @update:model-value="imageError = []; uploadError = ''" />
        </FormField>
      </form>
      <template #footer>
        <UiButton icon="close" variant="secondary" :disabled="uploading" @click="uploadOpen = false">{{ t('editor.cancel') }}</UiButton>
        <UiButton type="submit" form="avatar-image-upload" :loading="uploading" :disabled="!image">{{ t('admin.avatar-media.upload') }}</UiButton>
      </template>
    </UiModal>
  </div>
</template>
