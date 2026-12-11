<script setup lang="ts">
import UiForm from '@/components/forms/UiForm.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import type { SavedJobSearch } from '@/types/openapi.generated';
import { ref, watch } from 'vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import { validationErrors } from '@/components/forms/validationErrors';
import UiModal from '@/components/overlays/UiModal.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import { saveSearch } from '../api/candidateJobs';
import type { SearchSelection } from '../utils/searchFilters';

const props = defineProps<{ filters: SearchSelection; candidate: boolean; redirect: string }>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ saved: [search: SavedJobSearch] }>();
const { text: t } = useLanguageStore();
const title = ref('');
const busy = ref(false);
const error = ref('');
const titleError = ref('');

watch(open, (shown) => {
    if (!shown) return;
    title.value = props.filters.q?.slice(0, 100) ?? '';
    error.value = '';
    titleError.value = '';
}, { immediate: true });

async function submit() {
    if (busy.value) return;
    busy.value = true;
    titleError.value = '';
    error.value = '';
    try {
        const { data } = await saveSearch({ ...props.filters, title: title.value.trim() });
        open.value = false;
        emit('saved', data);
    } catch (reason) {
        const errors = validationErrors(reason);
        titleError.value = errors.title?.[0] ?? '';
        if (!titleError.value) error.value = errorMessage(reason, t('jobs.search.saveFailed'));
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <UiModal v-model:open="open" :title="t('candidate.ui.save-search')" :close-label="t('common.ui.close')" :busy="busy">
        <UiForm validation-route="audience.candidate.saved-searches.store" v-if="candidate" class="space-y-4" @submit="submit">
            <FormField name="title" icon="search" id="saved-job-search-title" :label="t('candidate.ui.name-this-search')" :error="titleError" required>
                <FormInput v-model="title" maxlength="100" data-autofocus />
            </FormField>
            <p v-if="error" role="alert" class="text-sm text-danger">{{ error }}</p>
            <div class="flex flex-wrap justify-end gap-2">
                <UiButton icon="close" variant="secondary" :disabled="busy" @click="open = false">{{ t('editor.cancel') }}</UiButton>
                <UiButton icon="save" type="submit" :loading="busy" :disabled="!title.trim()">{{ t('candidate.ui.save-search') }}</UiButton>
            </div>
        </UiForm>
        <div v-else class="space-y-4">
            <p>{{ t('jobs.search.signInToSave') }}</p>
            <UiButton variant="secondary" class="ui-button" data-variant="primary" :to="{ name: 'login', query: { redirect } }"><UiIcon name="login" size="inline" /> {{ t('navigation.login') }}</UiButton>
        </div>
    </UiModal>
</template>
