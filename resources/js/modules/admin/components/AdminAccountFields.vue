<script setup>
import { computed, nextTick, onScopeDispose, ref } from 'vue';
import { FormField, FormInput, FormSelect } from '@/components/forms';
import FormGroup from '@/components/forms/FormGroup.vue';
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import EditorFields from '@/components/candidates/EditorFields.vue';
import FormLocationSelect from '@/components/forms/FormLocationSelect.vue';
import { identityFields } from '@/modules/candidate-profile/components/editors/editorFields';
import { useLanguageStore } from '@/stores/language';
import { useAuthStore } from '@/stores/auth';
import { errorMessage } from '@/localization/apiErrors';
import { audienceAdminUsersProfile } from '@/generated/apiRoutes';
import { accessPrivateRecordResource } from '../api';
import AdminProfilePreferences from './AdminProfilePreferences.vue';

const props = defineProps({ kind: String, creating: Boolean, record: Object, types: Array, errors: Object });
const form = defineModel({ type: Object, required: true });
const { text: t } = useLanguageStore();
const auth = useAuthStore();
const roles = computed(() => [
    { value: 'candidate', label: t('common.ui.candidate'), icon: 'candidate' },
    { value: 'employer', label: t('common.ui.employer'), icon: 'companies' },
]);
const candidate = computed(() => form.value.role === 'candidate');
const language = identityFields.location.filter(field => field.type === 'managed-language');
const professional = identityFields.professional.map(field => field.key === 'professional_summary' ? { ...field, key: 'about' } : field);
const contacts = identityFields.contact.map(field => ({ ...field, key: field.key === 'additional_professional_links'
    ? 'other_links' : field.key.replace(/_url$/u, '') }));
const profileErrors = computed(() => Object.fromEntries(Object.entries(props.errors ?? {})
    .filter(([key]) => key.startsWith('profile.')).map(([key, error]) => [key.slice(8), error])));
const location = computed(() => ({ country: form.value.country_code, region: form.value.profile.region_id, city: form.value.profile.city_id }));
const pending = ref(false);
const contactFields = ref(null);
const hasIssues = fields => fields.some(field => Object.keys(profileErrors.value).some(key =>
    key === field.key || key.startsWith(field.key + '.') || key === field.key + '_document'));
const failure = ref('');
const controller = new AbortController();
onScopeDispose(() => controller.abort());

function setLocation(next) {
    form.value.country_code = next.country;
    if (candidate.value) Object.assign(form.value.profile, { region_id: next.region, city_id: next.city });
}

async function revealContacts() {
    if (pending.value || !props.record || form.value.contacts || form.value.justification.length < 10) return;
    pending.value = true;
    failure.value = '';
    try {
        const response = await accessPrivateRecordResource(audienceAdminUsersProfile(props.record.id),
            { justification: form.value.justification }, { signal: controller.signal, cache: false });
        form.value.initialContacts = response.data;
        form.value.contacts = { ...response.data };
        await nextTick();
        contactFields.value?.querySelector('input:not([type="hidden"]),textarea')?.focus();
    } catch (reason) {
        if (!controller.signal.aborted) failure.value = errorMessage(reason);
    } finally {
        pending.value = false;
    }
}
</script>

<template>
    <FormGroup icon="profile" :legend="t('admin.catalog.account')" class="ui-editor-group grid gap-4 sm:grid-cols-2">
        <FormField icon="profile" name="first_name" :label="t('common.firstName')" required :error="errors.first_name">
            <FormInput v-model.trim="form.first_name" maxlength="100" />
        </FormField>
        <FormField icon="profile" name="last_name" :label="t('common.lastName')" required :error="errors.last_name">
            <FormInput v-model.trim="form.last_name" maxlength="100" />
        </FormField>
        <FormField icon="email" name="email" :label="t('common.ui.email')" required :error="errors.email">
            <FormInput v-model.trim="form.email" type="email" maxlength="255" />
        </FormField>
        <FormField v-if="creating && kind === 'users'" icon="profile" name="role" :label="t('common.ui.role')" required :error="errors.role">
            <FormSelect v-model="form.role" :options="roles" />
        </FormField>
        <FormField v-if="form.role === 'admin'" icon="security" name="justification" required
            :label="t('admin.ui.access-justification')" :error="errors.justification">
            <FormInput v-model.trim="form.justification" minlength="10" maxlength="500" />
        </FormField>
    </FormGroup>
    <FormGroup icon="location" :legend="t('candidate.profile.section.location')" class="ui-editor-group grid gap-4">
        <EditorFields v-model="form" :fields="language" :errors="errors" identity />
        <FormField icon="location" name="country_code" :label="t('common.ui.location')"
            :error="errors.country_code ?? profileErrors.region_id ?? profileErrors.city_id">
            <FormLocationSelect :model-value="location" :max-level="candidate ? 'city' : 'country'" required-level="country"
                @update:model-value="setLocation" />
        </FormField>
    </FormGroup>
    <template v-if="candidate">
        <UiDisclosure icon="jobs" :summary="t('candidate.profile.section.professional')" class="space-y-4"
            :open="hasIssues(professional) || undefined">
            <EditorFields name-prefix="profile." v-model="form.profile" :fields="professional" :errors="profileErrors" identity />
        </UiDisclosure>
        <AdminProfilePreferences v-model="form.profile.preferences" :types="types" :errors="profileErrors" />
        <UiDisclosure icon="security" v-if="creating || auth.can('admin.pii')" :summary="t('candidate.profile.section.contact')"
            class="space-y-4" :open="Boolean(errors.justification) || hasIssues(contacts) || undefined">
            <template v-if="!creating">
                <FormField icon="security" name="justification" :label="t('admin.ui.access-justification')" :error="errors.justification">
                    <FormInput v-model.trim="form.justification" :readonly="pending" minlength="10" maxlength="500"
                        @keydown.enter.prevent="revealContacts" />
                </FormField>
                <UiButton v-if="!form.contacts" icon="security" variant="secondary" :disabled="form.justification.length < 10"
                    :loading="pending" @click="revealContacts">{{ t('admin.record.actions.reviewPrivateContacts') }}</UiButton>
                <UiAlert v-if="failure" variant="danger" :message="failure" announce />
            </template>
            <div v-if="form.contacts" ref="contactFields">
                <EditorFields v-model="form.contacts" name-prefix="profile." :fields="contacts" :errors="profileErrors" identity />
            </div>
        </UiDisclosure>
    </template>
</template>
