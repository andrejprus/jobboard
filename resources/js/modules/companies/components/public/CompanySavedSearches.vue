<script setup lang="ts">
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import { useConfirmation } from '@/composables/useConfirmation';
import UiForm from '@/components/forms/UiForm.vue';
import { computed, ref, useId, watch } from 'vue';
import { useRoute } from 'vue-router';
import { deleteCompanySearch, listCompanySearches, saveCompanySearch } from '../../api/companySearches';
import type { SavedCompanySearch } from '../../api/companySearches';
import { apiValidationErrors } from '@/api/errors';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { errorMessage } from '@/localization/apiErrors';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { fromQuery, toQuery } from './directoryCriteria';
import type { CompanyDirectorySelection } from './directoryCriteria';

const { confirmation, runConfirmed } = useConfirmation();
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
const failure = ref('');
const titleError = ref<string[]>([]);

async function load() {
    try {
        const { data } = await listCompanySearches();
        rows.value = data;
    } catch (reason) {
        failure.value = errorMessage(reason);
    }
}

watch(open, (shown) => {
    if (!shown) return;
    title.value = props.filters.q?.slice(0, 100) ?? '';
    titleError.value = [];
    failure.value = '';
    if (candidate.value) void load();
});

async function save() {
    busy.value = true;
    failure.value = '';
    titleError.value = [];
    try {
        const { data } = await saveCompanySearch(title.value.trim(), toQuery(props.filters));
        rows.value = [data, ...rows.value];
        title.value = '';
    } catch (reason) {
        titleError.value = apiValidationErrors(reason).title ?? [];
        if (!titleError.value.length) failure.value = errorMessage(reason);
    } finally {
        busy.value = false;
    }
}

function requestRemoval(search: SavedCompanySearch) {
    runConfirmed(() => ({
        title: t('confirmation.account.removeSearch'), description: search.title,
        confirmLabel: t('common.ui.remove'), confirmIcon: 'delete',
    }), () => remove(search.id));
}

async function remove(id: number) {
    busy.value = true;
    failure.value = '';
    try {
        await deleteCompanySearch(id);
        rows.value = rows.value.filter((row) => row.id !== id);
    } catch (reason) {
        return errorMessage(reason);
    } finally {
        busy.value = false;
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
                    <FormInput v-model="title" maxlength="100" />
                </FormField>
            </UiForm>
            <p v-if="failure" role="alert" class="text-sm text-danger">{{ failure }}</p>
            <ul v-if="rows.length" class="divide-y divide-subtle">
                <li v-for="row in rows" :key="row.id" class="ui-split py-2">
                    <UiButton icon="search" variant="ghost" class="min-w-0 wrap-anywhere" :disabled="busy" @click="apply(row)">{{ row.title }}</UiButton>
                    <UiButton variant="secondary" icon="delete" :aria-label="t('common.ui.remove') + ' · ' + row.title"
                        :disabled="busy" aria-haspopup="dialog" @click="requestRemoval(row)"><span class="sr-only">{{ t('common.ui.remove') }}</span></UiButton>
                </li>
            </ul>
        </div>
        <div v-else class="space-y-3">
            <p>{{ t('jobs.search.signInToSave') }}</p>
            <UiButton icon="login" :to="{ name: 'login', query: { redirect: route.fullPath } }">{{ t('navigation.login') }}</UiButton>
        </div>
        <template v-if="candidate" #footer>
            <UiButton variant="secondary" icon="close" :disabled="busy" @click="open = false">{{ t('editor.cancel') }}</UiButton>
            <UiButton :form="formId" type="submit" icon="save" :disabled="!title.trim()" :loading="busy">{{ t('candidate.ui.save-search') }}</UiButton>
        </template>
    </UiModal>
    <UiConfirmDialog v-bind="confirmation" />
</template>
