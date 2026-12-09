<script setup>
import { validationErrors } from '@/components/forms/validationErrors';
import { computed, ref } from 'vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import candidateApi from '../../api';
import { button, card, day, failure, link, primary, useCandidateResource } from '../../career';
import CandidatePagination from '../CandidatePagination.vue';
import CandidateExperienceForm from './CandidateExperienceForm.vue';
import EducationForm from './EducationForm.vue';
import CertificationForm from './CertificationForm.vue';
import SkillsEditor from './SkillsEditor.vue';
import LanguageEditor from './LanguageEditor.vue';
import PortfolioEditor from './PortfolioEditor.vue';

const props = defineProps({
    type: { type: String, required: true },
    skills: { type: Array, default: () => [] },
});
const emit = defineEmits(['saved']);
const sections = {
    work: { title: 'Work history', singular: 'position', component: CandidateExperienceForm },
    education: { title: 'Education', singular: 'education record', component: EducationForm },
    certificate: { title: 'Certifications', singular: 'certificate', component: CertificationForm },
    skill: { title: 'Professional skills', singular: 'skill', component: SkillsEditor },
    language: { title: 'Languages', singular: 'language', component: LanguageEditor },
    portfolio: { title: 'Portfolio', singular: 'project', component: PortfolioEditor },
};
const category = computed(() => sections[props.type]);
const editor = ref(null);
const draft = ref({});
const errors = ref({});
const problem = ref('');
const notice = ref('');
const pending = ref(false);
const confirming = ref(null);
const { data: entries, meta, busy, error, refresh } = useCandidateResource((page) =>
    candidateApi.get('/profile/entries', { params: { type: props.type, page } }),
);

const cardFields = {
    work: ['description', 'responsibilities', 'achievements'],
    education: ['description'],
    certificate: [],
    skill: [],
    language: [],
    portfolio: ['description'],
};
const commonNames = {
    private: 'Only me', employers: 'Eligible employers', public: 'Profile viewers',
};
const editingSkills = computed(() => [...props.skills, ...(editor.value?.skills ?? [])]);
const legacySkills = computed(() => props.type === 'skill' && meta.value.last_page === 1
    ? props.skills.filter(({ id }) => !(entries.value ?? []).some((record) => record.details.skill_id === id)) : []);

function start(record = null, defaults = {}) {
    confirming.value = null;
    errors.value = {};
    problem.value = '';
    notice.value = '';
    editor.value = record ?? { id: null };
    draft.value = { ...(props.type === 'portfolio' ? { visibility: 'private' } : {}), ...record?.details, ...defaults };
}

function multipart(type, values, editing) {
    const payload = new FormData();
    payload.set('type', type);
    if (editing) payload.set('_method', 'PATCH');

    const fields = {};
    for (const [key, value] of Object.entries(values)) {
        if (value instanceof File) {
            payload.append(`data[${key}]`, value);
        } else if (Array.isArray(value) && value.some((file) => file instanceof File)) {
            value.forEach((file, index) => payload.append(`data[${key}][${index}]`, file));
        } else {
            fields[key] = value === '' ? null : value;
        }
    }
    payload.set('data_json', JSON.stringify(fields));

    return payload;
}

async function run(action, message) {
    if (pending.value) return;
    pending.value = true;
    errors.value = {};
    problem.value = '';
    notice.value = '';
    try {
        await action();
        notice.value = message;
    } catch (reason) {
        errors.value = validationErrors(reason);
        problem.value = failure(reason, 'The entry could not be saved.');
    } finally {
        pending.value = false;
    }
}

async function save() {
    await run(async () => {
        const editing = editor.value.id;
        const path = editing ? `/profile/entries/${editing}` : '/profile/entries';
        const values = { ...draft.value };
        const attachments = Object.values(values).some((value) => value instanceof File || (Array.isArray(value) && value.some((file) => file instanceof File)));
        if (attachments) {
            await candidateApi.post(path, multipart(props.type, values, editing));
        } else {
            const data = Object.fromEntries(Object.entries(values).map(([field, value]) => [field, value === '' ? null : value]));
            if (editing) await candidateApi.patch(path, { data });
            else await candidateApi.post(path, { type: props.type, data });
        }
        editor.value = null;
        await refresh(editing ? meta.value.current_page : 1);
        emit('saved');
    }, 'Entry saved.');
}

async function remove() {
    await run(async () => {
        await candidateApi.delete(`/profile/entries/${confirming.value}`);
        confirming.value = null;
        await refresh(entries.value?.length === 1 ? Math.max(1, meta.value.current_page - 1) : meta.value.current_page);
        emit('saved');
    }, 'Entry removed.');
}

function canMove(index, direction) {
    return direction < 0 ? index > 0 || meta.value.current_page > 1
        : index < entries.value.length - 1 || meta.value.current_page < meta.value.last_page;
}

async function move(index, direction) {
    if (!canMove(index, direction)) return;
    await run(async () => {
        const entry = entries.value[index];
        let neighbor = entries.value[index + direction];
        let destination = meta.value.current_page;
        if (!neighbor) {
            destination += direction;
            const response = await candidateApi.get('/profile/entries', { params: { type: props.type, page: destination } });
            neighbor = direction < 0 ? response.data.at(-1) : response.data[0];
        }
        const ids = direction < 0 ? [entry.id, neighbor.id] : [neighbor.id, entry.id];
        await candidateApi.put('/profile/experience/order', { ids });
        await refresh(destination);
    }, 'Timeline order saved.');
}

function assetRemoval(asset) {
    const selected = draft.value.remove_asset_ids ?? [];
    draft.value = { ...draft.value, remove_asset_ids: selected.includes(asset.id)
        ? selected.filter((id) => id !== asset.id) : [...selected, asset.id] };
}

function title(record) {
    const value = record.details;
    if (props.type === 'skill') return record.skills?.[0]?.name ?? props.skills.find((skill) => skill.id === value.skill_id)?.name ?? 'Professional skill';
    return value.job_title ?? value.institution ?? value.name ?? value.language ?? value.title;
}

function subtitle(record) {
    const value = record.details;
    if (props.type === 'portfolio') return commonNames[value.visibility];
    return value.company_name ?? value.degree ?? value.issuer ?? value.overall_level ?? value.level;
}

function safeUrl(url) {
    return typeof url === 'string' && /^https?:\/\//i.test(url);
}
</script>

<template>
    <section :class="card" class="space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <h2 class="text-xl font-semibold text-strong">{{ category.title }}</h2>
            <button type="button" :class="primary" :disabled="busy || pending" @click="start()">Add {{ category.singular }}</button>
        </div>

        <p v-if="problem && !editor" role="alert" class="text-sm text-danger">{{ problem }}</p>
        <p v-if="notice" role="status" class="text-sm text-success">{{ notice }}</p>
        <form v-if="editor" class="space-y-4 rounded-lg border border-subtle bg-canvas p-4" @submit.prevent="save">
            <h3 class="font-semibold text-strong">{{ editor.id ? `Edit ${category.singular}` : `Add ${category.singular}` }}</h3>
            <FormErrorSummary :errors="errors" :field-ids="Object.fromEntries(Object.keys(errors).map((key) => [key, `candidate-entry-${['country_code', 'region_id', 'city_id'].includes(key) ? 'location' : key.split('.')[0]}`]))" focus-on-error />
            <p v-if="problem && !Object.keys(errors).length" role="alert" class="text-sm text-danger">{{ problem }}</p>
            <component :is="category.component" v-model="draft" :errors="errors" :busy="pending" :skills="editingSkills" />
            <label v-if="editor.document_url" class="block text-sm text-secondary">
                <input v-model="draft.remove_document" type="checkbox" class="mr-2">
                Remove attached certificate document
            </label>
            <fieldset v-if="editor.assets?.length" class="space-y-2">
                <legend class="font-medium text-strong">Existing files</legend>
                <label v-for="asset in editor.assets" :key="asset.id" class="block text-sm text-secondary">
                    <input type="checkbox" class="mr-2" :checked="draft.remove_asset_ids?.includes(asset.id)" @change="assetRemoval(asset)">
                    Remove {{ asset.name }}
                </label>
            </fieldset>
            <div class="flex flex-wrap gap-2">
                <button :class="primary" :disabled="pending">Save {{ category.singular }}</button>
                <button type="button" :class="button" :disabled="pending" @click="editor = null; problem = ''">Cancel</button>
            </div>
        </form>

        <StateBlock v-if="busy" state="loading" />
        <StateBlock v-else-if="error" state="error" :message="error" action-label="Try again" @action="refresh()" />
        <StateBlock v-else-if="!entries?.length && !legacySkills.length" :title="`No ${category.title.toLocaleLowerCase()} entries yet`" />
        <ol v-else :class="{ 'ms-2 border-s-2 border-subtle ps-5': type === 'work' }" class="space-y-3">
            <li v-for="(record, index) in entries" :key="record.id" class="relative space-y-3 rounded-lg border border-subtle bg-canvas p-4">
                <span v-if="type === 'work'" class="absolute start-0 top-5 -ms-7 size-3 rounded-full border-2 border-surface bg-primary" aria-hidden="true" />
                <div class="flex flex-wrap justify-between gap-3">
                    <div class="min-w-0">
                        <h3 class="break-words font-semibold text-strong">{{ title(record) }}</h3>
                        <p v-if="subtitle(record)" class="text-sm text-secondary">{{ subtitle(record) }}</p>
                        <p v-if="record.details.start_date || record.details.currently_working || record.details.currently_studying" class="text-sm text-secondary">
                            {{ [day(record.details.start_date), record.details.currently_working || record.details.currently_studying ? 'Present' : day(record.details.end_date)].filter(Boolean).join(' – ') }}
                        </p>
                        <p v-if="record.details.issue_date" class="text-sm text-secondary">
                            Issued {{ day(record.details.issue_date) }}
                            {{ record.details.does_not_expire ? ' · Does not expire' : (record.details.expiration_date ? ` · Expires ${day(record.details.expiration_date)}` : '') }}
                        </p>
                        <p v-if="record.details.years_of_experience != null" class="text-sm text-secondary">{{ record.details.years_of_experience }} years of experience</p>
                        <p v-if="record.details.completed_at" class="text-sm text-secondary">Completed {{ day(record.details.completed_at) }}</p>
                    </div>
                    <div class="flex flex-wrap items-start gap-2">
                        <button v-if="type === 'work'" type="button" :class="button" :disabled="pending || !canMove(index, -1)" @click="move(index, -1)">Move up</button>
                        <button v-if="type === 'work'" type="button" :class="button" :disabled="pending || !canMove(index, 1)" @click="move(index, 1)">Move down</button>
                        <button type="button" :class="button" :disabled="pending" @click="start(record)">Edit</button>
                        <button type="button" :class="button" :disabled="pending" @click="confirming = record.id">Remove</button>
                    </div>
                </div>

                <p v-for="key in cardFields[type].filter((key) => record.details[key])" :key="key" class="break-words whitespace-pre-wrap text-sm text-secondary">{{ record.details[key] }}</p>
                <div v-if="record.assets?.length" class="space-y-2">
                    <template v-for="asset in record.assets" :key="asset.id">
                        <img v-if="asset.kind === 'image'" :src="asset.url" :alt="record.details.title" class="max-h-48 max-w-full rounded-lg object-contain">
                        <a v-else :href="asset.url" :class="link" class="block break-words text-sm">{{ asset.name }}</a>
                    </template>
                </div>
                <div class="flex flex-wrap gap-3 text-sm">
                    <a v-if="record.document_url" :href="record.document_url" :class="link">Download certificate</a>
                    <a v-for="key in ['project_url', 'repository_url', 'credential_url', 'proof_url'].filter((key) => safeUrl(record.details[key]))"
                        :key="key" :href="record.details[key]" :class="link" rel="noopener noreferrer" target="_blank">
                        {{ { project_url: 'Project', repository_url: 'Repository', credential_url: 'Verify credential', proof_url: 'Supporting evidence' }[key] }}
                    </a>
                </div>
                <div v-if="confirming === record.id" class="flex flex-wrap items-center gap-2 text-sm text-secondary">
                    Remove this {{ category.singular }}?
                    <button type="button" :class="primary" :disabled="pending" @click="remove">Confirm removal</button>
                    <button type="button" :class="button" @click="confirming = null">Cancel</button>
                </div>
            </li>
            <li v-for="skill in legacySkills" :key="`legacy-${skill.id}`" class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-subtle bg-canvas p-4">
                <span class="font-medium">{{ skill.name }}</span>
                <button type="button" :class="button" @click="start(null, { skill_id: skill.id })">Add skill details</button>
            </li>
        </ol>
        <CandidatePagination :meta="meta" :busy="busy || pending" @page="refresh" />
    </section>
</template>
