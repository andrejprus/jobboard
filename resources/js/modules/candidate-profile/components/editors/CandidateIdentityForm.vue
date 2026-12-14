<script setup>
import { useCandidateEditor } from '@/modules/candidate-profile/useCandidateEditor';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { deleteAvatar, deleteCover, saveCandidateProfile, uploadAvatar, uploadCover } from '@/modules/candidate-profile/api';
import { useLanguageStore } from '@/stores/language';
import { validationErrors } from '@/components/forms/validationErrors';
import { computed, ref, watch } from 'vue';
import { safeRichTextUrl } from '@/components/forms/richTextContent';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import FormField from '@/components/forms/FormField.vue';
import FormImageUpload from '@/components/forms/FormImageUpload.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import { card, failure, link } from '../../../../composables/candidateWorkspace';
import { identityFields, identitySections, narrativeLengthErrors } from './editorFields';
import EditorFields from '@/components/candidates/EditorFields.vue';
import UiProgress from '@/components/feedback/UiProgress.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { useUploadProgress } from '@/composables/useUploadProgress';

const props = defineProps({
    profile: { type: Object, required: true },
    section: { type: String, required: true },
    avatarSrc: { type: String, default: '' },
});
const emit = defineEmits(['saved']);
const data = ref({});
const avatar = ref(null);
const cover = ref(null);
const errors = ref({});
const problem = ref('');
const notice = ref('');
const busy = ref(false);
const savingProfile = ref(false);
const uploadProgress = useUploadProgress();
const coverProgress = useUploadProgress();
const language = useLanguageStore();
const { text: uiText } = language;
const headlineMax = computed(() => props.profile.field_limits?.headline);
const fields = computed(() => {
    const registered = props.section === 'professional' ? props.profile.professional_form?.fields : undefined;
    return (registered ?? identityFields[props.section]).map((field) => field.key === 'headline' && Number.isInteger(headlineMax.value)
        ? { ...field, maxlength: undefined, maxSuggestionLength: headlineMax.value, description: uiText('candidate.profile.maxCharacters', undefined, { limit: headlineMax.value }) }
        : field);
});

watch(() => props.section, () => {
    data.value = { ...props.profile.profile };
    errors.value = {};
    problem.value = '';
    notice.value = '';
    avatar.value = null;
    cover.value = null;
}, { immediate: true });


function input() {
    const keys = fields.value.flatMap(({ type, key }) => {
        if (type === 'location') return ['country_code', 'region_id', 'city_id'];
        if (type === 'rich-text') return [key, `${key}_document`];
        return [key];
    });
    return Object.fromEntries(keys
        .filter((name) => data.value[name] !== undefined && JSON.stringify(data.value[name]) !== JSON.stringify(props.profile.profile[name]))
        .filter((name) => name !== 'preferred_locale' || data.value[name])
        .map((name) => [name, data.value[name] === '' ? null : data.value[name]]));
}

function fieldId(path) {
    const key = path.split('.')[0].replace(/_document$/, '');
    if (key === 'country_code') return 'candidate-profile-location';
    if (key === 'region_id' || key === 'city_id') return `candidate-profile-location-${key.replace('_id', '')}`;
    return `candidate-profile-${key === 'about' ? 'professional_summary' : key}`;
}

async function commit(action, successKey, editingPhoto = false) {
    if (busy.value) return null;
    busy.value = true;
    savingProfile.value = !editingPhoto;
    errors.value = {};
    problem.value = '';
    notice.value = '';
    try {
        const response = await action();
        if (!editingPhoto) data.value = { ...response.data.profile };
        emit('saved', response.data, editingPhoto);
        if (editingPhoto === 'cover') cover.value = null;
        else if (editingPhoto) avatar.value = null;
        notice.value = successKey;
        return response.data;
    } catch (reason) {
        const submittedFields = new Set(['avatar', 'cover', 'country_code', 'region_id', 'city_id', ...fields.value.map(({ key }) => key)]);
        errors.value = Object.fromEntries(Object.entries(validationErrors(reason)).filter(([key]) =>
            submittedFields.has(key.split('.')[0].replace(/_document$/, ''))));
        if (!Object.keys(errors.value).length) problem.value = failure(reason, uiText('errors.saveFailed'));
        return null;
    } finally {
        busy.value = false;
        savingProfile.value = false;
    }
}

function upload() {
    if (!avatar.value) return;
    const payload = new FormData();
    payload.set('avatar', avatar.value);
    commit(() => uploadProgress.send((onUploadProgress) => uploadAvatar(payload, { onUploadProgress })), 'candidate.profile.photoSaved', true);
}

function storeCover() {
    if (!cover.value) return;
    const payload = new FormData();
    payload.set('cover', cover.value);
    commit(() => coverProgress.send((onUploadProgress) => uploadCover(payload, { onUploadProgress })), 'candidate.cover.saved', 'cover');
}

const pendingChanges = computed(input);
const { confirmation, runConfirmed } = useCandidateEditor(() => Object.keys(pendingChanges.value).length > 0, () => busy.value);

function removeImage(isCover) {
    runConfirmed(() => ({
        title: uiText(isCover ? 'candidate.cover.remove' : 'candidate.ui.remove-photo'),
        description: uiText('confirmation.account.removeFile'),
        confirmLabel: uiText('common.ui.remove'), confirmIcon: 'delete',
    }), async () => {
        const saved = isCover ? await commit(() => deleteCover(), 'candidate.cover.removed', 'cover')
            : await commit(() => deleteAvatar(), 'candidate.profile.photoRemoved', true);
        return Boolean(saved) || problem.value || Object.values(errors.value).flat()[0] || false;
    });
}

const localIssues = computed(() => {
    const changes = pendingChanges.value;
    const invalid = narrativeLengthErrors(fields.value, changes, uiText);
    if (typeof changes.headline === 'string' && Array.from(changes.headline.trim()).length > headlineMax.value) {
        invalid.headline = [uiText('candidate.profile.maxCharacters', undefined, { limit: headlineMax.value })];
    }
    for (const { key, type, domain } of fields.value) {
        const value = changes[key];
        const urls = type === 'url' && value ? [value] : key === 'additional_professional_links' && Array.isArray(value) ? value : [];
        for (const url of urls) {
            const address = safeRichTextUrl(url);
            if (!address) {
                invalid[key] = [uiText('candidate.profile.linksHint')];
                break;
            }
            if (domain) {
                const host = new URL(address).hostname;
                if (host !== domain && host !== 'www.' + domain && !(domain === 'linkedin.com' && host.endsWith('.' + domain))) {
                    invalid[key] = [uiText('candidate.profile.linkDomain', undefined, { domain })];
                    break;
                }
            }
        }
    }
    return invalid;
});

async function save() {
    const changes = pendingChanges.value;
    const invalid = localIssues.value;
    if (Object.keys(invalid).length) {
        errors.value = invalid;
        problem.value = '';
        notice.value = '';
        return;
    }

    const saved = await commit(() => saveCandidateProfile(changes), 'candidate.profile.saved');
    const code = saved?.profile.preferred_locale;
    if (changes.preferred_locale && code) {
        try {
            await language.change(code, { alreadySaved: true });
        } catch (reason) {
            problem.value = failure(reason, uiText('candidate.profile.languageLoadingError'));
        }
    }
}
</script>

<template>
    <section :class="card" class="space-y-4">
        <UiHeading as="h2" class="ui-editor-heading text-section-heading">
            <UiIcon :name="identitySections[section].icon" size="navigation" decorative />
            <span>{{ uiText(identitySections[section].labelKey) }}</span>
        </UiHeading>
        <p v-if="section === 'contact'" class="text-sm text-secondary">
            {{ uiText('candidate.ui.sign-in-email') }} <span class="wrap-anywhere font-medium">{{ profile.email }}</span>.
            <UiLink :to="{ name: 'candidate.profile', query: { section: 'privacy' } }" purpose="text" :class="link">{{ uiText('candidate.profile.contactVisibility') }}</UiLink>
        </p>

        <UiRegion v-if="section === 'identity'" class="ui-editor-grid">
            <UiForm validation-route="audience.candidate.profile.avatar.store" class="candidate-record-media" @submit="upload">
                <FormField id="candidate-profile-avatar" icon="photo" :label="uiText('candidate.ui.profile-photo')" name="avatar"
                    :description="uiText('candidate.avatar.fileRequirements')" :error="errors.avatar" :disabled="busy">
                    <FormImageUpload v-model="avatar" accept=".jpg,.jpeg,.png,.webp" :max-size="5242880" :preview-label="uiText('candidate.ui.profile-photo')" @ready="upload" />
                </FormField>
                <UiProgress v-if="uploadProgress.active.value" :value="uploadProgress.percent.value" :label="uiText('candidate.ui.upload-photo')" show-value />
                <UiAvatar v-if="avatarSrc" :src="avatarSrc" :name="profile.name" :aria-label="uiText('candidate.ui.your-profile-photo')" size="md" />
                <UiButton v-if="profile.profile.avatar" icon="delete" variant="secondary" :disabled="busy"
                    aria-haspopup="dialog" @click="removeImage(false)">
                    {{ uiText('candidate.ui.remove-photo') }}
                </UiButton>
            </UiForm>
            <UiForm validation-route="audience.candidate.profile.cover.store" class="candidate-record-media" @submit="storeCover">
                <FormField id="candidate-profile-cover" icon="photo" name="cover" :label="uiText('candidate.cover.label')"
                    :description="uiText('candidate.cover.hint')" :error="errors.cover" :disabled="busy">
                    <FormImageUpload v-model="cover" accept=".jpg,.jpeg,.png,.webp" :max-size="5242880"
                        :preview-label="uiText('candidate.cover.label')" @ready="storeCover" />
                </FormField>
                <UiProgress v-if="coverProgress.active.value" :value="coverProgress.percent.value" :label="uiText('candidate.cover.label')" show-value />
                <UiButton v-if="profile.profile.cover_url" icon="delete" variant="secondary" :disabled="busy"
                    aria-haspopup="dialog" @click="removeImage(true)">
                    {{ uiText('candidate.cover.remove') }}
                </UiButton>
            </UiForm>
        </UiRegion>

        <UiForm validation-route="audience.candidate.profile.update" :validation-values="data" :validation-issues="localIssues" class="ui-editor-form" @submit="save">
            <FormErrorSummary v-if="Object.keys(errors).length && !errors.avatar && !errors.cover" :errors="errors" :title="uiText('auth.failure.validation')"
                :field-ids="Object.fromEntries(Object.keys(errors).map((field) => [field, fieldId(field)]))" focus-on-error />
            <EditorFields v-model="data" :fields="fields" :errors="errors" :busy="busy" identity />
            <p v-if="problem" role="alert" class="text-sm text-danger">{{ problem }}</p>
            <p v-if="notice" role="status" class="text-sm text-success">{{ uiText(notice) }}</p>
            <UiRegion class="ui-editor-actions">
                <UiButton icon="save" type="submit" :loading="savingProfile" :disabled="busy">
                    {{ uiText('candidate.profile.saveChanges') }}
                </UiButton>
            </UiRegion>
        </UiForm>
    </section>
    <UiConfirmDialog v-bind="confirmation" />
</template>
