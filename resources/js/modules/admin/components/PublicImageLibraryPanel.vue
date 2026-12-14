<script setup lang="ts">
import UiForm from '@/components/forms/UiForm.vue';
import { computed, onMounted, ref, useId } from 'vue';
import type { ManagedLanguage } from '@/api/localization';
import UiImage from '@/components/data-display/UiImage.vue';
import { imageVariant } from '@/components/data-display/imageVariants';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import { FormField, FormImageUpload, FormInput, FormSelect } from '@/components/forms';
import AvatarMediaResults from '@/modules/avatars/components/AvatarMediaResults.vue';
import { useLanguageStore } from '@/stores/language';
import { errorMessage } from '@/localization/apiErrors';
import { attachPublicImage, deletePublicImage, listPublicImages, updatePublicImage, uploadPublicImage, type PublicLibraryImage } from '../api/avatar-media';
import { useAdminQuery } from '../composables/useAdminQuery';

const language = useLanguageStore();
const { text: t } = language;
const languageOptions = computed(() => (language.languages as ManagedLanguage[])
    .map(({ code, name, native_name }) => ({ value: code, label: native_name ?? name })));
const page = ref(1);
const { data: images, meta, loading, error: listError, errorState, load } = useAdminQuery((signal) => listPublicImages({ signal, params: { page: page.value } }));
const imageFormId = useId();
const metadataFormId = useId();
const file = ref<File | null>(null);
const uploadOpen = ref(false);
const selected = ref<PublicLibraryImage | null>(null);
const deleting = ref<PublicLibraryImage | null>(null);
const editing = ref<PublicLibraryImage | null>(null);
const kind = ref('category');
const targetId = ref<string | number>('');
const alt = ref('');
const name = ref('');
const locale = ref(language.current);
const busy = ref(false);
const error = ref('');
const success = ref('');

function startUpload() {
    error.value = '';
    success.value = '';
    file.value = null;
    alt.value = '';
    uploadOpen.value = true;
}

function startPlacement(asset: PublicLibraryImage) {
    error.value = '';
    success.value = '';
    targetId.value = '';
    selected.value = asset;
}

async function submit() {
    if (busy.value) return;
    if (uploadOpen.value ? !file.value : !selected.value || !Number.isSafeInteger(Number(targetId.value)) || Number(targetId.value) < 1) return;
    busy.value = true;
    error.value = '';
    try {
        if (uploadOpen.value && file.value) {
            await uploadPublicImage(file.value, language.current, alt.value);
            uploadOpen.value = false;
            page.value = 1;
        } else if (selected.value) {
            await attachPublicImage(selected.value.id, kind.value, Number(targetId.value));
            selected.value = null;
        }
        success.value = 'media.saved';
        await load();
    } catch (failure) {
        error.value = errorMessage(failure);
    } finally {
        busy.value = false;
    }
}

function editMetadata(asset: PublicLibraryImage) {
    error.value = '';
    success.value = '';
    editing.value = asset;
    name.value = asset.name;
    chooseLocale(language.current);
}

function chooseLocale(value: string) {
    locale.value = value;
    alt.value = editing.value?.alt_text[value] ?? '';
}

async function saveMetadata() {
    if (!editing.value || !name.value.trim() || busy.value) return;
    busy.value = true;
    error.value = '';
    try {
        await updatePublicImage(editing.value.id, name.value.trim(), locale.value, alt.value);
        editing.value = null;
        success.value = 'media.saved';
        await load();
    } catch (failure) {
        error.value = errorMessage(failure);
    } finally {
        busy.value = false;
    }
}

async function remove() {
    if (!deleting.value || busy.value) return;
    busy.value = true;
    error.value = '';
    try {
        await deletePublicImage(deleting.value.id);
        deleting.value = null;
        success.value = 'media.removed';
        if (images.value?.length === 1 && page.value > 1) page.value -= 1;
        await load();
    } catch (failure) {
        error.value = errorMessage(failure);
    } finally {
        busy.value = false;
    }
}

function showPage(next: number) {
    page.value = next;
    return load();
}

onMounted(load);
</script>

<template>
    <div class="space-y-4">
        <UiButton icon="upload" @click="startUpload">{{ t('admin.avatar-media.upload') }}</UiButton>
        <UiAlert v-if="success" variant="success" :message="t(success)" announce />
        <AvatarMediaResults :loading="loading" :empty="!images?.length"
            :empty-message="t('admin.avatar-media.empty-catalog')" :error="listError" :error-state="errorState"
            :page="meta?.current_page" :last-page="meta?.last_page"
            @retry="load" @page="showPage">
            <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" role="list">
                <li v-for="asset in images" :key="asset.id" class="space-y-2 rounded-lg border border-control bg-surface p-3">
                    <UiImage :src="imageVariant(asset.image.url, 320)" :alt="asset.image.alt" :width="asset.image.width" :height="asset.image.height" aspect-ratio="16/9" />
                    <p class="wrap-anywhere font-semibold">{{ asset.name }}</p>
                    <p class="text-sm text-secondary">{{ t('admin.avatar-media.assignment-count') }} {{ asset.usage }}</p>
                    <UiButton icon="attachment" size="sm" variant="secondary" @click="startPlacement(asset)">{{ t('media.attach') }}</UiButton>
                    <UiButton icon="edit" size="sm" variant="ghost" @click="editMetadata(asset)">{{ t('common.ui.edit') }}</UiButton>
                    <UiButton v-if="asset.can_delete" icon="delete" size="sm" aria-haspopup="dialog" variant="ghost"
                        @click="error = ''; deleting = asset">{{ t('media.delete') }}</UiButton>
                </li>
            </ul>
        </AvatarMediaResults>
        <UiConfirmDialog :open="deleting !== null" :title="t('media.delete')" :description="deleting?.name"
            confirm-icon="delete" :confirm-label="t('media.delete')" :loading="busy" :close-on-confirm="false"
            @update:open="deleting = null" @confirm="remove">
            <UiAlert v-if="error" variant="danger" :message="error" announce />
        </UiConfirmDialog>
        <UiModal scrollable :editor-icon="uploadOpen ? 'upload' : 'attachment'" :open="uploadOpen || selected !== null" :title="uploadOpen ? t('admin.avatar-media.upload') : t('media.attach')"
            :busy="busy" @close="uploadOpen = false; selected = null">
            <UiForm :id="imageFormId" :validation-route="uploadOpen ? 'audience.admin.avatar-media.images.store' : 'audience.admin.avatar-media.images.assign'" class="ui-editor-form" @submit="submit">
                <UiAlert v-if="error" variant="danger" :message="error" announce />
                <template v-if="uploadOpen">
                    <FormField :name="'alt_text.' + language.current" icon="document" :label="t('media.alt')"><FormInput v-model="alt" maxlength="180" /></FormField>
                    <FormField name="image" icon="photo" :label="t('admin.avatar-media.image-file')" required>
                        <FormImageUpload v-model="file" accept=".jpg,.jpeg,.png,.webp" :max-size="5 * 1024 * 1024" :disabled="busy" @ready="submit" />
                    </FormField>
                </template>
                <template v-else>
                    <FormField name="kind" icon="category" :label="t('media.category')" required>
                        <FormSelect v-model="kind" :options="[{ value: 'category', label: t('media.category') }, { value: 'city', label: t('media.city') }, { value: 'job', label: t('media.job') }]" />
                    </FormField>
                    <FormField name="target_id" icon="statistics" :label="t('media.targetId')" required><FormInput v-model="targetId" type="number" min="1" /></FormField>
                </template>
            </UiForm>
            <template #footer>
                <UiButton icon="close" variant="secondary" :disabled="busy" @click="uploadOpen = false; selected = null">{{ t('editor.cancel') }}</UiButton>
                <UiButton icon="attachment" v-if="!uploadOpen" type="submit" :form="imageFormId" :loading="busy" :disabled="!targetId">
                    {{ t('media.attach') }}
                </UiButton>
            </template>
        </UiModal>
        <UiModal scrollable editor-icon="photo-album" :open="editing !== null" :title="t('common.ui.edit')" :busy="busy" @close="editing = null">
            <UiForm :id="metadataFormId" validation-route="audience.admin.avatar-media.images.update" class="ui-editor-form" @submit="saveMetadata">
                <UiAlert v-if="error" variant="danger" :message="error" announce />
                <FormField name="name" icon="edit" :label="t('common.recordName')" required><FormInput v-model="name" maxlength="150" required /></FormField>
                <FormField name="locale" icon="document" :label="t('media.altLanguage')" required>
                    <FormSelect :model-value="locale" flag-kind="language" :options="languageOptions"
                        @update:model-value="chooseLocale(String($event))" />
                </FormField>
                <FormField name="alt_text" icon="document" :label="t('media.alt')"><FormInput v-model="alt" maxlength="180" /></FormField>
            </UiForm>
            <template #footer>
                <UiButton icon="close" variant="secondary" :disabled="busy" @click="editing = null">{{ t('editor.cancel') }}</UiButton>
                <UiButton icon="save" type="submit" :form="metadataFormId" :loading="busy" :disabled="!name.trim()">{{ t('media.save') }}</UiButton>
            </template>
        </UiModal>
    </div>
</template>
