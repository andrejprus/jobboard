<script setup>
import { FormErrorSummary, FormField, FormInput } from '@/components/forms';
import UiButton from '@/components/ui/UiButton.vue';
import { validationErrors } from '@/components/forms/validationErrors';
import { createResumeAlert, deleteResumeAlert, listResumeAlerts } from '@/modules/resumes/api';
import { useLanguageStore } from '@/stores/language';
import { ref, onMounted } from 'vue';
import { errorMessage } from '@/localization/apiErrors';
import { nextPageParameters } from '@/api/pagination';
import CursorControls from '@/components/navigation/CursorControls.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import { readFailure } from '@/api/errors';

const alerts = ref([]);
const cursors = ref([null]);
const page = ref(0);
const next = ref(null);
const loading = ref(true);
const newAlert = ref({ name: '', keywords: '' });
const error = ref('');
const loadError = ref('');
const loadErrorState = ref('error');
const formError = ref('');
const formErrors = ref({});
const creating = ref(false);

const fetchAlerts = async () => {
    loading.value = true;
    error.value = '';
    loadError.value = '';
    loadErrorState.value = 'error';
    try {
        const cursor = cursors.value[page.value];
        const response = cursor ? await listResumeAlerts({ params: { cursor } }) : await listResumeAlerts();
        alerts.value = response.data;
        next.value = nextPageParameters(response)?.cursor ?? null;
    } catch (e) {
        loadError.value = errorMessage(e, uiText('employer.ui.failed-to-load-alerts'));
        loadErrorState.value = readFailure(e).state;
    } finally {
        loading.value = false;
    }
};

function nextPage() {
    if (!next.value || loading.value) return;
    cursors.value = [...cursors.value.slice(0, page.value + 1), next.value];
    page.value += 1;
    fetchAlerts();
}

function previousPage() {
    if (!page.value || loading.value) return;
    page.value -= 1;
    fetchAlerts();
}

const createAlert = async () => {
    formError.value = '';
    formErrors.value = {};
    creating.value = true;
    try {
        await createResumeAlert(newAlert.value);
        newAlert.value = { name: '', keywords: '' };
        cursors.value = [null];
        page.value = 0;
        await fetchAlerts();
    } catch (e) {
        // shown inline in the form, never in a blocking browser dialog
        formErrors.value = validationErrors(e);
        formError.value = errorMessage(e, uiText('employer.ui.failed-to-create-alert'));
    } finally {
        creating.value = false;
    }
};

const deleteAlert = async (id) => {
    if (!window.confirm(uiText('resumes.alerts.confirmDelete'))) return;
    error.value = '';
    try {
        await deleteResumeAlert(id);
        alerts.value = alerts.value.filter((item) => item.id !== id);
    } catch (e) {
        error.value = errorMessage(e, uiText('employer.ui.failed-to-delete-alert'));
    }
};

onMounted(fetchAlerts);

const { text: uiText } = useLanguageStore();
</script>

<template>
    <div class="py-6">
        <h1 class="text-page-title text-strong mb-6">{{ uiText('common.ui.resume-alerts') }}</h1>

        <!-- Create Alert Form -->
        <div class="bg-surface shadow sm:rounded-lg p-6 mb-6">
            <h2 class="text-card-title text-strong mb-4">{{ uiText('employer.ui.create-new-alert') }}</h2>
            <p v-if="formError && !Object.keys(formErrors).length" class="mb-4 text-sm text-danger" role="alert" data-test="form-error">{{ formError }}</p>
            <form @submit.prevent="createAlert" class="grid grid-cols-1 gap-y-6 sm:grid-cols-2 sm:gap-x-4">
                <FormErrorSummary class="sm:col-span-2" :errors="formErrors" focus-on-error data-test="form-error" />
                <FormField id="alert-name" name="name" :label="uiText('employer.ui.alert-name')" :error="formErrors.name" :loading="creating" required>
                    <FormInput v-model="newAlert.name" :placeholder="uiText('employer.alerts.nameExample')" />
                </FormField>
                <FormField id="alert-keywords" name="keywords" :label="uiText('employer.ui.keywords')" :error="formErrors.keywords" :loading="creating">
                    <FormInput v-model="newAlert.keywords" :placeholder="uiText('employer.alerts.keywordsExample')" />
                </FormField>
                <div class="sm:col-span-2">
                    <UiButton type="submit" :loading="creating">
                        {{ uiText(creating ? 'common.saving' : 'employer.ui.create-alert') }}
                    </UiButton>
                </div>
            </form>
        </div>

        <!-- Alerts List -->
        <p v-if="error" class="mb-4 text-danger" role="alert" data-test="list-error">{{ error }}</p>
        <StateBlock v-if="loading" state="loading" layout="list" />
        <StateBlock v-else-if="loadError" :state="loadErrorState" :message="loadError" :action-label="uiText('common.retry')" data-test="list-error" @action="fetchAlerts" />
        <StateBlock v-else-if="alerts.length === 0" state="empty" :title="uiText('employer.ui.no-alerts-configured')" />
        <div v-else class="bg-surface shadow overflow-hidden sm:rounded-md">
            <ul role="list" class="divide-y divide-subtle">
                <li v-for="item in alerts" :key="item.id" class="px-4 py-4 sm:px-6" data-test="alert">
                    <div class="flex items-center justify-between gap-3">
                        <div class="min-w-0 flex-1 space-y-1 wrap-anywhere">
                            <h3 class="text-card-title text-strong">{{ item.name }}</h3>
                            <p class="text-sm text-muted">{{ uiText('employer.ui.keywords-value1', undefined, { value1: (item.keywords) }) }}</p>
                        </div>
                        <button type="button" @click="deleteAlert(item.id)" class="text-danger hover:text-danger">{{ uiText('employer.ui.delete') }}</button>
                    </div>
                </li>
            </ul>
        </div>
        <CursorControls :previous="page > 0" :next="Boolean(next)" :busy="loading || Boolean(loadError)" class="mt-4"
            @previous="previousPage" @next="nextPage" />
    </div>
</template>
