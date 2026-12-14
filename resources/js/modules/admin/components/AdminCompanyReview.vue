<script setup>
import { computed, onScopeDispose, reactive, ref, watch } from 'vue';
import { CompanyVerificationStatus } from '@/generated/enums';
import { useLanguageStore } from '@/stores/language';
import { useAuthStore } from '@/stores/auth';
import { errorMessage } from '@/localization/apiErrors';
import { validationErrors } from '@/components/forms/validationErrors';
import { FormField, FormSelect, FormTextarea } from '@/components/forms';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import { updateAdminRecord } from '../api';
import { removeCompanyReview } from '../api/catalogEditor';
import { catalogs } from '../workbench';

const props = defineProps({ record: { type: Object, required: true } });
const emit = defineEmits(['saved']);
const auth = useAuthStore();
const { text: t } = useLanguageStore();
const options = computed(() => Object.values(CompanyVerificationStatus).map(value =>
    ({ value, label: t('enums.company_verification_status.' + value + '.label'), icon: 'verification' })));
const form = reactive({ action: 'review' });
const required = computed(() => form.publishing_restricted || ['additional_information_required', 'documents_requested', 'rejected', 'revoked'].includes(form.verification_status));
const pending = ref(false);
const confirm = ref(false);
const failure = ref('');
const errors = ref({});
const controller = new AbortController();
onScopeDispose(() => controller.abort());
watch(() => props.record, record => {
    Object.assign(form, { verification_status: record.verification_status, publishing_restricted: record.publishing_restricted,
        note: record.verification_note ?? '' });
}, { immediate: true });

async function save(remove = false) {
    if (pending.value) return;
    pending.value = true;
    errors.value = {};
    failure.value = '';
    try {
        if (remove) await removeCompanyReview(props.record.id, controller.signal);
        else await updateAdminRecord(catalogs.companies.update(props.record.id), { ...form }, { signal: controller.signal });
        if (!controller.signal.aborted) emit('saved');
    } catch (reason) {
        errors.value = validationErrors(reason);
        failure.value = errorMessage(reason);
    } finally {
        pending.value = false;
        confirm.value = false;
    }
}
</script>

<template>
    <UiDisclosure icon="verification" :summary="t('enums.company_review_action.review.label')" class="space-y-4 border-t border-subtle pt-4">
        <UiForm validation-route="audience.admin.companies.update" :validation-values="form" class="grid gap-3" @submit="save()">
            <UiAlert v-if="failure" variant="danger" :message="failure" announce />
            <FormField name="verification_status" icon="verification" :label="t('navigation.admin.verification')" required :error="errors.verification_status">
                <FormSelect v-model="form.verification_status" :options="options" :disabled="pending" />
            </FormField>
            <FormField name="publishing_restricted" icon="security" :error="errors.publishing_restricted">
                <FormCheckbox v-model="form.publishing_restricted" icon="security" :label="t('admin.record.fields.publishingRestricted')" :disabled="pending" />
            </FormField>
            <FormField name="note" icon="document" :label="t('admin.record.fields.verificationNote')" :required="required" :error="errors.note">
                <FormTextarea v-model.trim="form.note" maxlength="1000" rows="3" :disabled="pending" />
            </FormField>
            <div class="flex flex-wrap gap-2">
                <UiButton type="submit" icon="save" :loading="pending">{{ t('admin.ui.save-entry') }}</UiButton>
                <UiButton v-if="record.has_verification_review && auth.can('admin.users.roles')" icon="delete" variant="danger"
                    :disabled="pending" @click="confirm = true">{{ t('admin.catalog.reviewRemove') }}</UiButton>
            </div>
        </UiForm>
        <UiConfirmDialog v-model:open="confirm" :title="t('admin.catalog.reviewRemove')" :description="t('admin.catalog.reviewReset')"
            :confirm-label="t('common.ui.remove')" :loading="pending" :close-on-confirm="false" @confirm="save(true)" />
    </UiDisclosure>
</template>
