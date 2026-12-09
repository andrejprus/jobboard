<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import api from '@/services/api';
import StateBlock from '@/components/feedback/StateBlock.vue';
import candidateApi from '../api';
import { button, card, day, link, primary, useCandidateResource, useMutation } from '../career';
import { entryFields, fieldPayload, formValues, personal, preferences, professional } from '../profileFields';
import CandidateFields from './CandidateFields.vue';
import CandidatePagination from './CandidatePagination.vue';

const props = defineProps({ skills: { type: Array, default: () => [] } });
const types = { work: 'Work history', education: 'Education', certificate: 'Certificates', language: 'Languages', skill: 'Skill details' };
const sections = { personal: 'Personal information', professional: 'Professional profile', preferences: 'Job preferences' };
const lookups = ref({});
const requestedLookups = new Set();
const registry = {
    country: 'countries', city: 'cities', profession: 'positions', position: 'positions', currency: 'currencies',
    language: 'languages', education_level: 'education_levels', category_ids: 'categories',
    job_type_ids: 'employment_types', job_type_id: 'employment_types',
};
const baseProfileFields = computed(() => ({ personal, professional, preferences })[section.value]);
const section = ref('personal');
const list = ref('work');
const form = ref({});
const entryForm = ref({});
const editing = ref(null);
const editorOpen = ref(false);
const pendingDelete = ref(null);

const profileFields = computed(() => baseProfileFields.value.map(withOptions));
const careerFields = computed(() => entryFields[list.value]
    .filter((field) => field.key !== 'ends_at' || !entryForm.value.current)
    .map(withOptions));

function withOptions(field) {
    if (['skill_id', 'skill_ids'].includes(field.key)) {
        return { ...field, options: props.skills.map((skill) => ({ value: skill.id, label: skill.name })) };
    }
    const choices = lookups.value[registry[field.key]];
    if (!choices) return field;

    return field.type === 'select' || field.type === 'multi'
        ? { ...field, options: choices.map((record) => ({ value: record.id, label: record.name })) }
        : { ...field, suggestions: choices.map((record) => ({ value: field.key === 'currency' ? record.code : record.name, label: record.name })) };
}

const profile = useCandidateResource(async () => {
    const response = await candidateApi.get('/profile');
    loadForm(response.data.profile);
    return response;
});
const entries = useCandidateResource((page) => candidateApi.get('/profile/entries', { params: { type: list.value, page } }));
const profileChange = useMutation();
const entryChange = useMutation();

function loadForm(data) {
    form.value = formValues(section.value === 'preferences' ? data?.preferences : data, profileFields.value);
}

function selectSection(value) {
    section.value = value;
    profileChange.issue.value = '';
    profileChange.notice.value = '';
    loadForm(profile.data.value?.profile);
}

async function saveProfile() {
    await profileChange.mutate(async () => {
        const payload = fieldPayload(form.value, profileFields.value);
        const response = await candidateApi.patch('/profile', section.value === 'preferences' ? { preferences: payload } : payload);
        profile.data.value = response.data;
        loadForm(response.data.profile);
    }, 'Profile saved.');
}

function selectType(type) {
    list.value = type;
    editorOpen.value = false;
    pendingDelete.value = null;
    entryChange.issue.value = '';
    entryChange.notice.value = '';
    entries.refresh();
}

function beginEntry(item = null) {
    editing.value = item?.id ?? null;
    entryForm.value = formValues(item?.details, entryFields[list.value]);
    editorOpen.value = true;
}

async function saveEntry() {
    const success = await entryChange.mutate(async () => {
        const values = fieldPayload(entryForm.value, careerFields.value);
        const url = editing.value ? `/profile/entries/${editing.value}` : '/profile/entries';
        if (values.document instanceof File) {
            const multipart = new FormData();
            multipart.set('type', list.value);
            if (editing.value) multipart.set('_method', 'PATCH');
            for (const [key, value] of Object.entries(values)) {
                if (value !== null) multipart.set(`data[${key}]`, value);
            }
            await candidateApi.post(url, multipart);
        } else if (editing.value) {
            await candidateApi.patch(url, { data: values });
        } else {
            await candidateApi.post(url, { type: list.value, data: values });
        }
    }, 'Entry saved.');
    if (success) {
        editorOpen.value = false;
        await Promise.all([entries.refresh(), profile.refresh()]);
    }
}

async function removeEntry() {
    const success = await entryChange.mutate(() => candidateApi.delete(`/profile/entries/${pendingDelete.value}`), 'Entry removed.');
    if (success) {
        pendingDelete.value = null;
        await Promise.all([entries.refresh(), profile.refresh()]);
    }
}

function titleOf(entry) {
    const details = entry.details;
    if (entry.type === 'skill') return props.skills.find((skill) => skill.id === Number(details.skill_id))?.name ?? 'Professional skill';
    return details.position ?? details.institution ?? details.name ?? details.language;
}
function descriptionOf(entry) {
    const details = entry.details;
    return details.company ?? details.specialty ?? details.issuer ?? details.proficiency;
}

async function loadLookups() {
    const kinds = new Set([...baseProfileFields.value, ...entryFields[list.value]].map((field) => registry[field.key]).filter(Boolean));
    await Promise.allSettled([...kinds].map(async (kind) => {
        if (requestedLookups.has(kind)) return;
        requestedLookups.add(kind);
        try {
            const response = await api.get(`/v1/public/references/${kind}`, { params: { per_page: 50 } });
            lookups.value[kind] = response.data.data;
        } catch {
            requestedLookups.delete(kind);
        }
    }));
}

onMounted(loadLookups);
watch([section, list], loadLookups);
</script>

<template>
    <div class="mb-6 space-y-5">
        <section :class="card" aria-label="Profile details">
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg font-semibold text-slate-900">Career profile</h2>
                <span v-if="profile.data.value" class="text-sm text-slate-600">{{ profile.data.value.completion.percent }}% complete</span>
            </div>

            <div class="mb-4 flex flex-wrap gap-2">
                <button v-for="(label, name) in sections" :key="name" type="button" :class="section === name ? primary : button"
                    :aria-pressed="section === name" :disabled="profileChange.saving.value" @click="selectSection(name)">{{ label }}</button>
            </div>
            <StateBlock v-if="profile.busy.value && !profile.data.value" state="loading" />
            <StateBlock v-else-if="profile.error.value" state="error" :message="profile.error.value" action-label="Try again" @action="profile.refresh()" />
            <form v-else-if="profile.data.value" class="space-y-4" @submit.prevent="saveProfile">
                <p v-if="section === 'personal'" class="text-sm text-slate-600">Account email <span class="font-medium">{{ profile.data.value.email }}</span>. <RouterLink to="/candidate/privacy" :class="link">Manage visibility</RouterLink></p>
                <CandidateFields v-model="form" :fields="profileFields" />
                <p v-if="profileChange.issue.value" role="alert" class="text-sm text-red-700">{{ profileChange.issue.value }}</p>
                <p v-if="profileChange.notice.value" role="status" class="text-sm text-emerald-700">{{ profileChange.notice.value }}</p>
                <button :class="primary" :disabled="profileChange.saving.value">Save {{ sections[section].toLowerCase() }}</button>
            </form>
        </section>

        <section :class="card" aria-label="Professional history">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg font-semibold text-slate-900">{{ types[list] }}</h2>
                <button type="button" :class="primary" :disabled="entryChange.saving.value" @click="beginEntry()">Add entry</button>
            </div>
            <div class="mb-4 flex flex-wrap gap-2">
                <button v-for="(label, type) in types" :key="type" type="button" :class="list === type ? primary : button"
                    :aria-pressed="list === type" :disabled="entryChange.saving.value" @click="selectType(type)">{{ label }}</button>
            </div>
            <p v-if="entryChange.issue.value" role="alert" class="mb-3 text-sm text-red-700">{{ entryChange.issue.value }}</p>
            <p v-if="entryChange.notice.value" role="status" class="mb-3 text-sm text-emerald-700">{{ entryChange.notice.value }}</p>
            <form v-if="editorOpen" class="mb-5 space-y-4 rounded-lg border border-slate-200 bg-slate-50 p-4" @submit.prevent="saveEntry">
                <h3 class="font-medium text-slate-900">{{ editing ? 'Edit entry' : 'New entry' }}</h3>
                <CandidateFields v-model="entryForm" :fields="careerFields" />
                <button :class="primary" :disabled="entryChange.saving.value">Save entry</button>
                <button type="button" :class="button" class="ml-2" :disabled="entryChange.saving.value" @click="editorOpen = false">Cancel</button>
            </form>
            <StateBlock v-if="entries.busy.value" state="loading" />
            <StateBlock v-else-if="entries.error.value" state="error" :message="entries.error.value" action-label="Try again" @action="entries.refresh()" />
            <StateBlock v-else-if="!entries.data.value?.length" title="No entries yet" message="Add the details you want to keep on your professional profile." />
            <ol v-else :class="{ 'ml-2 border-l-2 border-primary-200 pl-5': list === 'work' }" class="space-y-3">
                <li v-for="entry in entries.data.value" :key="entry.id" class="relative rounded-md bg-slate-50 p-4">
                    <span v-if="list === 'work'" class="absolute top-5 -left-7 h-3 w-3 rounded-full border-2 border-white bg-primary-700" aria-hidden="true" />
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h3 class="font-semibold text-slate-900">{{ titleOf(entry) }}</h3>
                            <p v-if="descriptionOf(entry)" class="text-sm text-slate-700">{{ descriptionOf(entry) }}</p>
                        </div>
                        <div class="flex gap-2">
                            <button type="button" :class="button" @click="beginEntry(entry)">Edit</button>
                            <button type="button" :class="button" @click="pendingDelete = entry.id">Remove</button>
                        </div>
                    </div>
                    <p v-if="entry.details.starts_at || entry.details.current" class="mt-1 text-sm text-slate-600">{{ day(entry.details.starts_at) }} – {{ entry.details.current ? 'Present' : day(entry.details.ends_at) }}</p>
                    <p v-if="entry.details.duties || entry.details.description" class="mt-2 text-sm whitespace-pre-wrap text-slate-700">{{ entry.details.duties || entry.details.description }}</p>
                    <p v-if="entry.details.technologies?.length" class="mt-2 text-sm text-slate-600">{{ entry.details.technologies.join(' · ') }}</p>
                    <a v-if="entry.document_url" :href="entry.document_url" :class="link" class="mt-2 inline-block text-sm">Download certificate</a>
                    <div v-if="pendingDelete === entry.id" class="mt-4 flex flex-wrap items-center gap-2 text-sm">
                        Remove this entry?
                        <button type="button" :class="primary" :disabled="entryChange.saving.value" @click="removeEntry">Confirm removal</button>
                        <button type="button" :class="button" @click="pendingDelete = null">Cancel</button>
                    </div>
                </li>
            </ol>
            <CandidatePagination :meta="entries.meta.value" :busy="entries.busy.value" @page="entries.refresh" />
        </section>
    </div>
</template>
