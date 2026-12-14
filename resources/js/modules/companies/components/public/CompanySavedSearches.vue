<script setup lang="ts">
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import { useConfirmation } from '@/composables/useConfirmation';
import FormEditable from '@/components/forms/FormEditable.vue';
import UiForm from '@/components/forms/UiForm.vue';
import { computed, ref, useId, watch } from 'vue';
import { useRoute } from 'vue-router';
import { deleteCompanySearch, listCompanySearches, renameCompanySearch, saveCompanySearch } from '../../api/companySearches';
import type { SavedCompanySearch } from '../../api/companySearches';
import { apiValidationErrors } from '@/api/errors';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { errorMessage } from '@/localization/apiErrors';
import type { AccountResponse } from '@/types/openapi.generated';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { fromQuery, toQuery } from './directoryCriteria';
import type { CompanyDirectorySelection } from './directoryCriteria';

const { confirmation, runConfirmed, dismiss } = useConfirmation();
const props = defineProps<{ filters: CompanyDirectorySelection }>();
const emit = defineEmits<{ apply: [selection: CompanyDirectorySelection] }>();
const { text: t } = useLanguageStore();
const route = useRoute();
const auth = useAuthStore();
const candidate = computed(() => auth.isSeeker);
const formId = useId();
const open = ref(false);
const title = ref('');
const rows = ref<SavedCompanySearch[]>([]);
const busy = ref(false);
const page = ref(1);
const lastPage = ref(1);
const editing = ref<number>();
const loading = ref(false);
const locked = computed(() => busy.value || loading.value || editing.value != null);
const failure = ref('');
const titleError = ref<string[]>([]);
let generation = 0;
let read: AbortController | undefined;

async function rename(id: number, title: string) {
    const active = generation;
    busy.value = true;
    try {
        const { data } = await renameCompanySearch(id, { title });
        return data?.id === id ? data.title : '';
    } finally {
        if (active === generation) busy.value = false;
    }
}

async function load(target = 1) {
    read?.abort();
    const active = new AbortController();
    read = active;
    loading.value = true;
    failure.value = '';
    try {
        const { data, meta } = await listCompanySearches(target, active.signal);
        if (active.signal.aborted) return;
        rows.value = data;
        page.value = meta.current_page ?? target;
        lastPage.value = meta.last_page ?? 1;
    } catch (reason) {
        if (!active.signal.aborted) failure.value = errorMessage(reason);
    } finally {
        if (!active.signal.aborted) loading.value = false;
    }
}

watch(() => (auth.user as AccountResponse['data'] | null)?.id, () => { open.value = false; });
watch(open, (shown, _, onCleanup) => {
    if (!shown) return;
    onCleanup(() => {
        ++generation;
        read?.abort();
        dismiss();
        editing.value = undefined;
        busy.value = loading.value = false;
        rows.value = [];
        page.value = lastPage.value = 1;
        title.value = '';
        titleError.value = [];
        failure.value = '';
    });
    title.value = props.filters.q?.slice(0, 100) ?? '';
    if (candidate.value) void load();
});

async function save() {
    if (locked.value) return;
    const active = generation;
    busy.value = true;
    failure.value = '';
    titleError.value = [];
    try {
        await saveCompanySearch(title.value.trim(), toQuery(props.filters));
        if (active !== generation) return;
        await load();
        title.value = '';
    } catch (reason) {
        if (active !== generation) return;
        titleError.value = apiValidationErrors(reason).title ?? [];
        if (!titleError.value.length) failure.value = errorMessage(reason);
    } finally {
        if (active === generation) busy.value = false;
    }
}

function requestRemoval(search: SavedCompanySearch) {
    runConfirmed(() => ({
        title: t('confirmation.account.removeSearch'), description: search.title,
        confirmLabel: t('common.ui.remove'), confirmIcon: 'delete',
    }), () => remove(search.id));
}

async function remove(id: number) {
    const active = generation;
    busy.value = true;
    failure.value = '';
    try {
        await deleteCompanySearch(id);
        if (active !== generation) return;
        rows.value = rows.value.filter((row) => row.id !== id);
        if (lastPage.value > 1) await load(rows.value.length ? page.value : Math.max(1, page.value - 1));
    } catch (reason) {
        return errorMessage(reason);
    } finally {
        if (active === generation) busy.value = false;
    }
}

function apply(search: SavedCompanySearch) {
    const query = Object.fromEntries(Object.entries(search.filters).filter(([, value]) => value != null)
        .map(([key, value]) => [key, typeof value === 'boolean' ? String(Number(value)) : String(value)]));
    emit('apply', fromQuery(query));
    open.value = false;
}
</script>

<template>
    <UiButton icon="favorites" variant="secondary" @click="open = true">{{ t('company.directory.savedSearches') }}</UiButton>
    <UiModal v-model:open="open" editor-icon="favorites" scrollable :title="t('company.directory.savedSearches')" :close-label="t('common.ui.close')" :busy="busy">
        <div v-if="candidate" class="space-y-4">
            <UiForm :id="formId" validation-route="audience.candidate.company-searches.store" class="ui-editor-form" @submit="save">
                <FormField name="title" icon="search" id="saved-company-search-title" :label="t('candidate.ui.name-this-search')" :error="titleError" required>
                    <FormInput v-model="title" :disabled="locked" maxlength="100" />
                </FormField>
            </UiForm>
            <p v-if="failure" role="alert" class="text-sm text-danger">{{ failure }}</p>
            <UiLoadingState v-if="loading" layout="list" />
            <ul v-else-if="rows.length" class="divide-y divide-subtle">
                <li v-for="row in rows" :key="row.id" class="ui-split py-2">
                    <FormEditable name="title" icon="search" class="min-w-0 flex-1" :label="t('candidate.ui.name-this-search')"
                        :model-value="row.title" required :maxlength="100" :disabled="locked && editing !== row.id"
                        validation-route="audience.candidate.company-searches.rename" :validation-route-params="{ id: row.id }"
                        :save="(value: string) => rename(row.id, value)" @editing="editing = $event ? row.id : undefined" @saved="row.title = $event">
                        <template #preview="{ value }">
                            <UiButton icon="search" variant="ghost" class="min-w-0 wrap-anywhere" :disabled="locked" @click="apply(row)">{{ value }}</UiButton>
                        </template>
                    </FormEditable>
                    <UiButton variant="secondary" icon="delete" :aria-label="t('common.ui.remove') + ' · ' + row.title"
                        :disabled="locked" aria-haspopup="dialog" @click="requestRemoval(row)"><span class="sr-only">{{ t('common.ui.remove') }}</span></UiButton>
                </li>
            </ul>
            <UiPagination v-if="lastPage > 1" :page="page" :last-page="lastPage" :disabled="locked" compact @update:page="load" />
        </div>
        <div v-else class="space-y-3">
            <p>{{ t('jobs.search.signInToSave') }}</p>
            <UiButton icon="login" :to="{ name: 'login', query: { redirect: route.fullPath } }">{{ t('navigation.login') }}</UiButton>
        </div>
        <template v-if="candidate" #footer>
            <UiButton variant="secondary" icon="close" :disabled="busy" @click="open = false">{{ t('editor.cancel') }}</UiButton>
            <UiButton :form="formId" type="submit" icon="save" :disabled="locked || !title.trim()" :loading="busy">{{ t('candidate.ui.save-search') }}</UiButton>
        </template>
    </UiModal>
    <UiConfirmDialog v-bind="confirmation" />
</template>
