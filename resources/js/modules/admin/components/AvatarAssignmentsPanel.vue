<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiForm from '@/components/forms/UiForm.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import { computed, nextTick, onMounted, ref, useId, watch } from 'vue';
import { validationErrors } from '@/components/forms/validationErrors';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import { FormField, FormSearchInput, FormSelect } from '@/components/forms';
import UiModal from '@/components/overlays/UiModal.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { errorMessage } from '@/localization/apiErrors';
import AvatarMediaResults from '@/modules/avatars/components/AvatarMediaResults.vue';
import AvatarPicker from '@/modules/avatars/components/AvatarPicker.vue';
import { useLanguageStore } from '@/stores/language';
import { assignAvatar, listAvatarAssignments, listAvatars } from '../api/avatar-media';
import { useAdminQuery } from '../composables/useAdminQuery';

const { text: t } = useLanguageStore();
const search = ref('');
const appliedSearch = ref('');
const status = ref('');
const page = ref(1);
const editing = ref(null);
const selection = ref(null);
const pickerSearch = ref('');
const pickerPage = ref(1);
const saving = ref(false);
const assignmentError = ref('');
const selectionError = ref([]);
const pickerForm = useId();
watch(selection, () => { selectionError.value = []; assignmentError.value = ''; });
const saved = ref(false);
const changed = computed(() => (editing.value?.avatar?.id ?? null) !== (selection.value?.id ?? null));
const accounts = useAdminQuery((signal) => listAvatarAssignments({
    signal,
    params: { page: page.value, q: appliedSearch.value || undefined, status: status.value || undefined },
}));
const choices = useAdminQuery((signal) => listAvatars({
    signal,
    params: { page: pickerPage.value, q: pickerSearch.value || undefined, assignable: 1, per_page: 9 },
}));

function showPage(next) {
    page.value = next;
    return accounts.load();
}

function applyFilters() {
    appliedSearch.value = search.value.trim();
    return showPage(1);
}

function showChoices(next) {
    pickerPage.value = next;
    return choices.load();
}

function filterChoices(search) {
    pickerSearch.value = search;
    return showChoices(1);
}

function edit(account) {
    editing.value = account;
    selection.value = account.avatar;
    assignmentError.value = '';
    saved.value = false;
    filterChoices('');
}

async function save() {
    if (!editing.value || !changed.value || saving.value) return;
    const user = editing.value.id;
    saving.value = true;
    assignmentError.value = '';

    try {
        await assignAvatar(user, selection.value?.id ?? null);
        editing.value = null;
        saved.value = true;
        await accounts.load();
        if (accounts.meta.value && page.value > accounts.meta.value.last_page) {
            await showPage(accounts.meta.value.last_page);
        }
        await nextTick();
        (document.getElementById(`avatar-edit-${user}`) ?? document.getElementById('avatar-account-search'))?.focus();
    } catch (failure) {
        selectionError.value = validationErrors(failure).avatar_asset_id ?? [];
        if (!selectionError.value.length) assignmentError.value = errorMessage(failure);
    } finally {
        saving.value = false;
    }
}

onMounted(accounts.load);
</script>

<template>
  <div class="space-y-4">
    <UiForm validation-route="audience.admin.avatar-media.assignments" class="flex flex-wrap items-start gap-3" @submit="applyFilters">
      <FormField id="avatar-account-search" name="q" icon="profile" class="min-w-0 flex-1 basis-56" :label="t('admin.avatar-media.search-accounts')">
        <FormSearchActions>
          <FormSearchInput v-model="search" maxlength="120" />
          <template #actions>
            <UiButton icon="search" type="submit" variant="secondary">{{ t('common.ui.search') }}</UiButton>
          </template>
        </FormSearchActions>
      </FormField>
      <FormField name="status" icon="verification" class="min-w-0 basis-48" :label="t('admin.avatar-media.assignment-status')">
        <FormSelect v-model="status" @change="applyFilters">
          <template #options>
            <option value="">{{ t('admin.avatar-media.all-accounts') }}</option>
            <option value="assigned">{{ t('admin.avatar-media.assigned') }}</option>
            <option value="unassigned">{{ t('admin.avatar-media.unassigned') }}</option>
          </template>
        </FormSelect>
      </FormField>
    </UiForm>
    <UiAlert v-if="saved" variant="success" :message="t('admin.avatar-media.assignment-saved')" announce dismissible @dismiss="saved = false" />
    <AvatarMediaResults :loading="accounts.loading.value" :empty="!accounts.data.value?.length"
      :empty-message="t('admin.avatar-media.empty-assignments')" :error="accounts.error.value" :error-state="accounts.errorState.value"
      :page="accounts.meta.value?.current_page" :last-page="accounts.meta.value?.last_page"
      @retry="accounts.load" @page="showPage">
      <ul class="grid gap-3 lg:grid-cols-2" :aria-label="t('admin.avatar-media.assignments')">
        <li v-for="account in accounts.data.value" :key="account.id"
          class="flex min-w-0 flex-wrap items-center justify-between gap-3 rounded-lg border border-control bg-surface p-3">
          <div class="flex min-w-0 items-center gap-3">
            <UiAvatar :name="account.name" :src="account.avatar?.preview_url ?? ''" :size="48" decorative />
            <div class="min-w-0 wrap-anywhere">
              <p class="text-sm font-semibold text-strong">{{ account.name }}</p>
              <p class="text-sm text-secondary">{{ account.avatar?.name ?? t('admin.avatar-media.unassigned') }}</p>
            </div>
          </div>
          <UiButton :id="`avatar-edit-${account.id}`" icon="edit" variant="secondary" size="sm" :aria-label="`${t('admin.avatar-media.change')} · ${account.name}`"
            @click="edit(account)">{{ t('admin.avatar-media.change') }}</UiButton>
        </li>
      </ul>
    </AvatarMediaResults>

    <UiModal scrollable editor-icon="profile" :open="editing !== null" :title="t('admin.avatar-media.choose')" :description="editing?.name" :busy="saving" size="lg" @close="editing = null">
      <div v-if="editing" class="ui-editor-form">
        <UiAlert v-if="assignmentError" variant="danger" :message="assignmentError" announce />
        <UiRegion layout="toolbar">
          <div class="flex min-w-0 items-center gap-3">
            <UiAvatar :name="editing.name" :src="selection?.preview_url ?? ''" :size="64" decorative />
            <p class="min-w-0 wrap-anywhere text-sm">
              <span v-if="!changed" class="block text-secondary">{{ t('admin.avatar-media.current') }}</span>
              <span class="font-semibold">{{ selection?.name ?? t('admin.avatar-media.unassigned') }}</span>
            </p>
          </div>
          <UiButton icon="delete" v-if="selection" variant="ghost" :disabled="saving" @click="selection = null">
            {{ t('admin.avatar-media.remove-assignment') }}
          </UiButton>
        </UiRegion>
        <AvatarPicker validation-route="audience.admin.avatar-media.index" v-model="selection" :items="choices.data.value ?? []" :loading="choices.loading.value"
          :form-id="pickerForm" :user-id="editing.id" :selection-error="selectionError" @save="save"
          :error="choices.error.value" :error-state="choices.errorState.value" :disabled="saving"
          :page="choices.meta.value?.current_page" :last-page="choices.meta.value?.last_page"
          :label="t('admin.avatar-media.choose')" :search-label="t('admin.avatar-media.search-images')"
          :submit-label="t('common.ui.search')" :empty-message="t('admin.avatar-media.empty-picker')"
          @search="filterChoices" @page="showChoices" @retry="choices.load" />
      </div>
      <template #footer>
        <UiButton icon="close" variant="secondary" :disabled="saving" @click="editing = null">{{ t('editor.cancel') }}</UiButton>
        <UiButton icon="save" type="submit" :form="pickerForm" :loading="saving" :disabled="!changed">{{ t('admin.avatar-media.save-assignment') }}</UiButton>
      </template>
    </UiModal>
  </div>
</template>
