<script setup>
import { computed, onMounted, onScopeDispose, ref } from 'vue';
import UiModal from '@/components/overlays/UiModal.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiForm from '@/components/forms/UiForm.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import { validationErrors } from '@/components/forms/validationErrors';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import { useLanguageStore } from '@/stores/language';
import { errorMessage } from '@/localization/apiErrors';
import { catalogs } from '../workbench';
import { useAdminQuery } from '../composables/useAdminQuery';
import { loadAdminRecord } from '../api';
import { fetchJobTypes, saveCatalogRecord } from '../api/catalogEditor';
import AdminCatalogFields from './AdminCatalogFields.vue';

const props = defineProps({ kind: { type: String, required: true }, record: Object });
const emit = defineEmits(['close', 'saved']);
const language = useLanguageStore();
const { text: t } = language;
const saving = ref(false);
const errors = ref({});
const failure = ref('');
const fields = ref({});
const creating = !props.record;
const account = ['users', 'candidates'].includes(props.kind);
const routeName = ['audience.admin', account ? 'users' : props.kind, creating ? 'store' : 'replace'].join('.');
const title = computed(() => [t(creating ? 'admin.ui.add-entry' : 'common.ui.edit'),
    props.record?.name ?? props.record?.title ?? t('navigation.admin.' + props.kind)].join(' · '));
const controller = new AbortController();
let attempt;
const { data, error, errorState, load } = useAdminQuery(async (signal) => {
    const source = !creating && props.kind === 'candidates'
        ? (await loadAdminRecord(catalogs.users.show(props.record.id), { signal, cache: false })).data
        : props.record;
    const types = props.kind === 'jobs' ? await fetchJobTypes({ signal, params: { lang: language.current } }) : [];
    if (!signal.aborted) fields.value = initialValues(source);
    return { data: { types } };
});

function initialValues(record) {
    if (account) {
        return {
            first_name: record?.first_name ?? '', last_name: record?.last_name ?? '',
            ...(creating ? { role: 'candidate', email: '' } : {}),
        };
    }
    if (props.kind === 'companies') {
        return { name: record?.name ?? '', website: record?.website ?? '', ...(creating ? { owner_id: null } : {}) };
    }
    return {
        title: record?.title ?? '', description: record?.description ?? '', location: record?.location ?? '',
        category_id: record?.category_id ?? null, job_type_id: record?.job_type_id ?? null,
        salary_range: record?.salary_range ?? '', ...(creating ? { company_id: null } : {}),
    };
}

async function save() {
    if (saving.value || !data.value) return;
    saving.value = true;
    errors.value = {};
    failure.value = '';
    try {
        const payload = { ...fields.value };
        for (const key of ['website', 'salary_range']) {
            if (payload[key] === '') payload[key] = null;
        }
        const body = JSON.stringify(payload);
        if (attempt?.body !== body) attempt = { body, key: crypto.randomUUID() };
        const response = await saveCatalogRecord(props.kind, props.record?.id ?? null, payload, attempt.key, controller.signal);
        if (!controller.signal.aborted) emit('saved', response.data);
    } catch (reason) {
        if (controller.signal.aborted) return;
        errors.value = validationErrors(reason);
        if (!Object.keys(errors.value).length) failure.value = errorMessage(reason);
    } finally {
        saving.value = false;
    }
}

onMounted(load);
onScopeDispose(() => controller.abort());
</script>

<template>
  <UiModal open scrollable size="lg" :title="title" :busy="saving" :close-on-backdrop="false"
    :close-label="t('common.ui.close')" @close="emit('close')">
    <StateBlock v-if="error" :state="errorState" :message="error" :action-label="t('common.retry')" @action="load" />
    <StateBlock v-else-if="!data" state="loading" />
    <UiForm v-else :validation-route="routeName" :validation-values="fields" class="space-y-4" @submit="save">
      <FormErrorSummary :errors="errors" focus-on-error />
      <UiAlert v-if="failure" variant="danger" :message="failure" announce />
      <UiAlert v-if="creating && account" :message="t('admin.catalog.activation')" />
      <UiAlert v-if="creating && !account" :message="t('admin.catalog.draft')" />
      <fieldset :disabled="saving" class="min-w-0">
        <AdminCatalogFields v-model="fields" :types="data.types" :kind="kind" :creating="creating" :errors="errors" />
      </fieldset>
      <div class="flex flex-wrap justify-end gap-2">
        <UiButton icon="close" variant="secondary" :disabled="saving" @click="emit('close')">{{ t('editor.cancel') }}</UiButton>
        <UiButton icon="save" type="submit" :loading="saving">{{ t('admin.ui.save-entry') }}</UiButton>
      </div>
    </UiForm>
  </UiModal>
</template>
