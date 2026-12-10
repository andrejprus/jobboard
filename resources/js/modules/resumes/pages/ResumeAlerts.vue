<script setup>
import UiButton from '@/components/ui/UiButton.vue';
import { validationErrors } from '@/components/forms/validationErrors';
import { createResumeAlert, deleteResumeAlert, listResumeAlerts } from '@/modules/resumes/api';
import { useLanguageStore } from '@/stores/language';
import { ref, onMounted } from 'vue';
import { errorMessage } from '@/localization/apiErrors';
import { nextPageParameters } from '@/api/pagination';
import CursorControls from '@/components/navigation/CursorControls.vue';

const alerts = ref([]);
const cursors = ref([null]);
const page = ref(0);
const next = ref(null);
const loading = ref(false);
const newAlert = ref({ name: '', keywords: '' });
const error = ref('');
const formError = ref('');
const formErrors = ref({});
const creating = ref(false);

const fetchAlerts = async () => {
    loading.value = true;
    error.value = '';
    try {
        const cursor = cursors.value[page.value];
        const response = cursor ? await listResumeAlerts({ params: { cursor } }) : await listResumeAlerts();
        alerts.value = response.data;
        next.value = nextPageParameters(response)?.cursor ?? null;
    } catch (e) {
        error.value = errorMessage(e, uiText('employer.ui.failed-to-load-alerts'));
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
    if (!window.confirm('Delete this alert?')) return;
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
    <div class="max-w-7xl mx-auto py-6 sm:px-6 lg:px-8">
        <h1 class="text-page-title font-bold text-strong mb-6">{{ uiText('common.ui.resume-alerts') }}</h1>

        <!-- Create Alert Form -->
        <div class="bg-surface shadow sm:rounded-lg p-6 mb-6">
            <h2 class="text-card-title font-medium text-strong mb-4">{{ uiText('employer.ui.create-new-alert') }}</h2>
            <p v-if="formError" class="mb-4 text-sm text-danger" role="alert" data-test="form-error">{{ formError }}</p>
            <form @submit.prevent="createAlert" class="grid grid-cols-1 gap-y-6 sm:grid-cols-2 sm:gap-x-4">
                <div>
                    <label for="alert-name" class="block text-sm font-medium text-secondary">{{ uiText('employer.ui.alert-name') }}</label>
                    <input id="alert-name" type="text" v-model="newAlert.name" required
                        class="form-control mt-1"
                        :placeholder="uiText('employer.alerts.nameExample')">
                    <p v-if="formErrors.name" class="mt-1 text-sm text-danger">{{ formErrors.name[0] }}</p>
                </div>
                <div>
                    <label for="alert-keywords" class="block text-sm font-medium text-secondary">{{ uiText('employer.ui.keywords') }}</label>
                    <input id="alert-keywords" type="text" v-model="newAlert.keywords"
                        class="form-control mt-1"
                        :placeholder="uiText('employer.alerts.keywordsExample')">
                    <p v-if="formErrors.keywords" class="mt-1 text-sm text-danger">{{ formErrors.keywords[0] }}</p>
                </div>
                <div class="sm:col-span-2">
                    <UiButton type="submit" :disabled="creating">
                        {{ uiText('employer.ui.create-alert') }}
                    </UiButton>
                </div>
            </form>
        </div>

        <!-- Alerts List -->
        <p v-if="error" class="mb-4 text-danger" role="alert" data-test="list-error">{{ error }}</p>
        <div v-if="loading" class="text-center">{{ uiText('common.ui.loading') }}</div>
        <div v-else-if="alerts.length === 0" class="text-center text-muted">{{ uiText('employer.ui.no-alerts-configured') }}</div>
        <div v-else class="bg-surface shadow overflow-hidden sm:rounded-md">
            <ul role="list" class="divide-y divide-subtle">
                <li v-for="item in alerts" :key="item.id" class="px-4 py-4 sm:px-6" data-test="alert">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-card-title font-medium text-strong">{{ item.name }}</h3>
                            <p class="mt-1 max-w-2xl text-sm text-muted">{{ uiText('employer.ui.keywords-value1', undefined, { value1: (item.keywords) }) }}</p>
                        </div>
                        <button type="button" @click="deleteAlert(item.id)" class="text-danger hover:text-danger">{{ uiText('employer.ui.delete') }}</button>
                    </div>
                </li>
            </ul>
        </div>
        <CursorControls :previous="page > 0" :next="Boolean(next)" :busy="loading" class="mt-4"
            @previous="previousPage" @next="nextPage" />
    </div>
</template>
