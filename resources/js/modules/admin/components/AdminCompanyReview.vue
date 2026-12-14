<script setup>
import { computed, onScopeDispose, reactive, ref, watch } from 'vue';
import { CompanyVerificationStatus } from '@/generated/enums';
import { useLanguageStore } from '@/stores/language';
import { useAuthStore } from '@/stores/auth';
import { errorMessage } from '@/localization/apiErrors';
import { validationErrors } from '@/components/forms/validationErrors';
import { FormField, FormSelect, FormTextarea } from '@/components/forms';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import { useConfirmation } from '@/composables/useConfirmation';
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
const { confirmation, runConfirmed, dismiss, cancel } = useConfirmation();
const reviewChanged = computed(() => form.verification_status !== props.record.verification_status
    || form.publishing_restricted !== props.record.publishing_restricted);
function review(remove = false) {
    if (!remove && !reviewChanged.value) return save();
    void runConfirmed(() => {
        const status = (value) => t('enums.company_verification_status.' + value + '.label');
        const detail = [
            props.record.verification_status !== form.verification_status
                && status(props.record.verification_status) + ' → ' + status(form.verification_status),
            props.record.publishing_restricted !== form.publishing_restricted
                && t(form.publishing_restricted ? 'admin.record.actions.restrictPublishing' : 'admin.record.actions.restorePublicationAccess'),
            form.note,
        ].filter(Boolean);
        return {
            title: t(remove ? 'admin.catalog.reviewRemove' : 'enums.company_review_action.review.label'),
            description: [props.record.name, remove ? t('admin.catalog.reviewReset') : detail.join(' · ')].join(' · '),
            confirmLabel: t(remove ? 'common.ui.remove' : 'admin.ui.save-entry'), confirmIcon: remove ? 'delete' : 'verification',
            variant: remove || form.publishing_restricted ? 'danger' : 'primary',
        };
    }, () => auth.can('admin.companies') && (!remove || auth.can('admin.users.roles')) && save(remove));
}
const failure = ref('');
const errors = ref({});
const controller = new AbortController();
onScopeDispose(() => controller.abort());
watch(() => props.record, record => {
    cancel();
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
        if (!remove && Object.keys(errors.value).length) dismiss();
        return failure.value;
    } finally {
        pending.value = false;
    }
}
</script>

<template>
    <UiDisclosure icon="verification" :summary="t('enums.company_review_action.review.label')" class="space-y-4">
        <UiForm validation-route="audience.admin.companies.update" :validation-values="form" class="ui-editor-grid" @submit="review()">
            <UiAlert v-if="failure" class="ui-editor-wide" variant="danger" :message="failure" announce />
            <FormField name="verification_status" icon="verification" :label="t('navigation.admin.verification')" required :error="errors.verification_status">
                <FormSelect v-model="form.verification_status" :options="options" :disabled="pending" />
            </FormField>
            <FormField name="publishing_restricted" class="self-end" icon="security" :error="errors.publishing_restricted">
                <FormCheckbox v-model="form.publishing_restricted" icon="security" :label="t('admin.record.fields.publishingRestricted')" :disabled="pending" />
            </FormField>
            <FormField name="note" class="ui-editor-wide" icon="document" :label="t('admin.record.fields.verificationNote')" :required="required" :error="errors.note">
                <FormTextarea v-model.trim="form.note" maxlength="1000" rows="3" :disabled="pending" />
            </FormField>
            <UiRegion class="ui-editor-actions ui-editor-wide">
                <UiButton v-if="record.has_verification_review && auth.can('admin.users.roles')" icon="delete" variant="danger"
                    :disabled="pending" aria-haspopup="dialog" @click="review(true)">{{ t('admin.catalog.reviewRemove') }}</UiButton>
                <UiButton type="submit" icon="save" :aria-haspopup="reviewChanged ? 'dialog' : undefined" :loading="pending">{{ t('admin.ui.save-entry') }}</UiButton>
            </UiRegion>
        </UiForm>
        <UiConfirmDialog v-bind="confirmation" />
    </UiDisclosure>
</template>
