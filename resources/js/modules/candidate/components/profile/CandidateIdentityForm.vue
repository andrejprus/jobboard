<script setup>
import { validationErrors } from '@/components/forms/validationErrors';
import { computed, ref, watch } from 'vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import FormField from '@/components/forms/FormField.vue';
import FormImageUpload from '@/components/forms/FormImageUpload.vue';
import candidateApi from '../../api';
import { button, card, failure, link, primary } from '../../career';
import { identityFields } from './editorFields';
import EditorFields from './EditorFields.vue';

const props = defineProps({
    profile: { type: Object, required: true },
    section: { type: String, required: true },
});
const emit = defineEmits(['saved']);
const data = ref({});
const avatar = ref(null);
const errors = ref({});
const problem = ref('');
const notice = ref('');
const busy = ref(false);
const fields = computed(() => identityFields[props.section]);
const titles = { identity: 'Personal identity', professional: 'Professional profile', contact: 'Contacts and links', location: 'Location and localization' };

watch(() => props.section, () => {
    data.value = { ...props.profile.profile };
    errors.value = {};
    problem.value = '';
    notice.value = '';
    avatar.value = null;
}, { immediate: true });


function input() {
    const keys = fields.value.flatMap((field) => field.type === 'location' ? ['country_code', 'region_id', 'city_id'] : [field.key]);
    return Object.fromEntries(keys.filter((name) => data.value[name] !== undefined)
        .map((name) => [name, data.value[name] === '' ? null : data.value[name]]));
}

async function commit(action, success, editingPhoto = false) {
    if (busy.value) return;
    busy.value = true;
    errors.value = {};
    problem.value = '';
    notice.value = '';
    try {
        const response = await action();
        if (!editingPhoto) data.value = { ...response.data.profile };
        emit('saved', response.data);
        avatar.value = null;
        notice.value = success;
    } catch (reason) {
        errors.value = validationErrors(reason);
        if (!Object.keys(errors.value).length) problem.value = failure(reason, 'The profile could not be saved.');
    } finally {
        busy.value = false;
    }
}

function upload() {
    if (!avatar.value) return;
    const payload = new FormData();
    payload.set('avatar', avatar.value);
    commit(() => candidateApi.post('/profile/avatar', payload), 'Profile photo saved.', true);
}
</script>

<template>
    <section :class="card" class="space-y-4">
        <h2 class="text-xl font-semibold text-strong">{{ titles[section] }}</h2>
        <p v-if="section === 'contact'" class="text-sm text-secondary">
            Sign-in email <span class="font-medium">{{ profile.email }}</span>.
            <RouterLink to="/candidate/privacy" :class="link">Choose who can see your contact information.</RouterLink>
        </p>

        <form v-if="section === 'identity'" class="grid items-start gap-4 rounded-lg border border-subtle bg-canvas p-4 sm:grid-cols-[auto_1fr]" @submit.prevent="upload">
            <img v-if="profile.profile.avatar" :src="profile.profile.avatar" alt="Your profile photo" class="size-24 rounded-xl border border-subtle object-cover">
            <div class="space-y-3">
                <FormField id="candidate-profile-avatar" label="Profile photo" name="avatar" description="JPEG, PNG or WebP, up to 5 MB." :error="errors.avatar" :disabled="busy">
                    <FormImageUpload v-model="avatar" accept=".jpg,.jpeg,.png,.webp" :max-size="5242880" />
                </FormField>
                <div class="flex flex-wrap gap-2">
                    <button :class="primary" :disabled="busy || !avatar">Upload photo</button>
                    <button v-if="profile.profile.avatar" type="button" :class="button" :disabled="busy"
                        @click="commit(() => candidateApi.delete('/profile/avatar'), 'Profile photo removed.', true)">Remove photo</button>
                </div>
            </div>
        </form>

        <form class="space-y-4" @submit.prevent="commit(() => candidateApi.patch('/profile', input()), 'Profile saved.')">
            <FormErrorSummary v-if="Object.keys(errors).length && !errors.avatar" :errors="errors"
                :field-ids="Object.fromEntries(Object.keys(errors).map((field) => [field, `candidate-profile-${['country_code', 'region_id', 'city_id'].includes(field) ? 'location' : field.split('.')[0]}`]))" focus-on-error />
            <EditorFields v-model="data" :fields="fields" :errors="errors" :busy="busy" identity />
            <p v-if="problem" role="alert" class="text-sm text-danger">{{ problem }}</p>
            <p v-if="notice" role="status" class="text-sm text-success">{{ notice }}</p>
            <button :class="primary" :disabled="busy">Save {{ titles[section].toLocaleLowerCase() }}</button>
        </form>
    </section>
</template>
