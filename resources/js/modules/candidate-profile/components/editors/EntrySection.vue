<script setup>
import { useCandidateEditor } from '@/modules/candidate-profile/useCandidateEditor';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import * as apiRoutes from '@/generated/apiRoutes';

import UiButton from '@/components/ui/UiButton.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { FormCheckbox, FormGroup } from '@/components/forms';
import { deleteProfileEntry, listProfileEntries, reorderExperience, storeProfileEntry, updateProfileEntry } from '@/modules/candidate-profile/api';
import { validationErrors } from '@/components/forms/validationErrors';
import { computed, nextTick, ref, useId, useTemplateRef, watch } from 'vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import UiTimeline from '@/components/data-display/UiTimeline.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import ProfileEntryCard from './ProfileEntryCard.vue';
import { useLanguageStore } from '@/stores/language';
import { card, failure, useCandidateResource } from '../../../../composables/candidateWorkspace';
import UiPagination from '@/components/navigation/UiPagination.vue';
import CandidateExperienceForm from './CandidateExperienceForm.vue';
import EducationForm from './EducationForm.vue';
import CertificationForm from './CertificationForm.vue';
import SkillsEditor from './SkillsEditor.vue';
import LanguageEditor from './LanguageEditor.vue';
import PortfolioEditor from './PortfolioEditor.vue';
import { certificateFields, educationFields, experienceFields, languageFields, legacyExperienceAchievements, narrativeLengthErrors, portfolioFields, skillFields } from './editorFields';

const props = defineProps({
    type: { type: String, required: true },
    icon: { type: String, default: 'document' },
    skills: { type: Array, default: () => [] },
});
const emit = defineEmits(['saved']);
const language = useLanguageStore();
const { text: t } = language;
const sections = {
    work: { title: 'settings.ui.work-history', singular: 'candidate.records.item.work', component: CandidateExperienceForm, fields: [...experienceFields, legacyExperienceAchievements] },
    education: { title: 'candidate.records.section.education', singular: 'candidate.records.item.education', component: EducationForm, fields: educationFields },
    certificate: { title: 'candidate.records.section.certificates', singular: 'candidate.records.item.certificate', component: CertificationForm, fields: certificateFields },
    skill: { title: 'components.ui.professional-skills', singular: 'candidate.records.item.skill', component: SkillsEditor, fields: skillFields },
    language: { title: 'candidate.records.section.languages', singular: 'candidate.records.item.language', component: LanguageEditor, fields: languageFields },
    portfolio: { title: 'candidate.ui.portfolio', singular: 'candidate.records.item.portfolio', component: PortfolioEditor, fields: portfolioFields },
};
const category = computed(() => {
    const section = sections[props.type];
    return { ...section, title: t(section.title), singular: t(section.singular) };
});
const editor = ref(null);
const editorTitle = useTemplateRef('editorTitle');
const editorId = useId();
let trigger;
const draft = ref({});
const errors = ref({});
const problem = ref('');
const notice = ref('');
const pending = ref(false);
const initialDraft = ref('');
function draftKey() {
    // Switching an existing file off and back on leaves the editor clean.
    const { remove_document, remove_asset_ids, ...values } = draft.value;
    if (remove_document) values.remove_document = true;
    if (remove_asset_ids?.length) values.remove_asset_ids = remove_asset_ids;
    return JSON.stringify(values);
}
const { confirmation, canLeave, ask, runConfirmed } = useCandidateEditor(
    () => Boolean(editor.value && initialDraft.value !== draftKey()),
    // Once the write succeeds the editor closes. A list refresh must not eat the next navigation.
    () => Boolean(editor.value && pending.value),
);
const editorFields = computed(() => new Set([
    ...category.value.fields.map(({ key }) => key), 'country_code', 'region_id', 'city_id', 'remove_document', 'remove_asset_ids',
]));
const { data: entries, meta, busy, error, errorState, refresh } = useCandidateResource((page) =>
    listProfileEntries({ params: { type: props.type, page } }),
);
watch(() => language.current, () => refresh(meta.value.current_page ?? 1));

const editingSkills = computed(() => {
    const stored = entries.value?.find(({ id }) => id === editor.value?.id);
    return [...(stored?.skills ?? editor.value?.skills ?? []), ...props.skills];
});
const legacyWorkAchievements = computed(() => {
    const details = editor.value?.details;
    return details && !Array.isArray(details.achievement_items) && Boolean(details.achievements_document || details.achievements);
});
const legacySkills = computed(() => props.type === 'skill' && meta.value.last_page === 1
    ? props.skills.filter(({ id }) => !(entries.value ?? []).some((record) => record.details.skill_id === id)) : []);
const skillLevels = [...skillFields.find(({ key }) => key === 'proficiency_level').options].reverse();
const entryGroups = computed(() => {
    const records = entries.value ?? [];
    if (props.type !== 'skill') return [{ key: 'all', records, legacy: [] }];

    return [
        ...skillLevels.map(({ value, labelKey }) => ({
            key: value, labelKey, records: records.filter(({ details }) => details.proficiency_level === value), legacy: [],
        })),
        {
            key: 'unspecified',
            labelKey: 'candidate.ui.not-specified',
            records: records.filter(({ details }) => !skillLevels.some(({ value }) => details.proficiency_level === value)),
            legacy: legacySkills.value,
        },
    ].filter(({ records, legacy }) => records.length || legacy.length);
});

async function start(record = null, defaults = {}) {
    const source = document.activeElement;
    if (editor.value && !await canLeave()) return;
    trigger = source;
    errors.value = {};
    problem.value = '';
    notice.value = '';
    editor.value = record ?? { id: null };
    draft.value = { ...(props.type === 'portfolio' ? { visibility: 'private' } : {}), ...record?.details, ...defaults };
    initialDraft.value = draftKey();
    nextTick(() => editorTitle.value?.focus());
}

async function cancelEdit() {
    if (!await canLeave()) return;
    editor.value = null;
    problem.value = '';
    await nextTick();
    if (trigger?.isConnected) trigger.focus();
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

async function run(action, messageKey) {
    if (pending.value) return false;
    pending.value = true;
    errors.value = {};
    problem.value = '';
    notice.value = '';
    try {
        if (await action() === false) return false;
        notice.value = t(messageKey);
        return true;
    } catch (reason) {
        const issues = validationErrors(reason);
        errors.value = Object.fromEntries(Object.entries(issues)
            .filter(([path]) => editorFields.value.has(path.split('.')[0].replace(/_document$/, ''))));
        problem.value = failure(reason, t('errors.saveFailed'));
        return false;
    } finally {
        pending.value = false;
    }
}

async function savePortfolioImage(image) {
    if (props.type !== 'portfolio' || !editor.value?.id) return;
    const id = editor.value.id;
    await run(async () => {
        const response = await storeProfileEntry(apiRoutes.audienceCandidateProfileEntriesUpdate(id), multipart('portfolio', { image }, true));
        editor.value = response.data;
        delete draft.value.image;
        await refresh(meta.value.current_page);
    }, 'candidate.records.saved');
}

const removingFiles = computed(() => Boolean(draft.value.remove_document || draft.value.remove_asset_ids?.length));
const localIssues = computed(() => narrativeLengthErrors(category.value.fields, draft.value, t));

async function save() {
    const issues = localIssues.value;
    if (Object.keys(issues).length) {
        errors.value = issues;
        problem.value = '';
        notice.value = '';
        return;
    }

    if (removingFiles.value) {
        const names = editor.value.assets?.filter((item) => draft.value.remove_asset_ids?.includes(item.id)).map((item) => item.name);
        if (!await ask(() => ({
            title: t('confirmation.account.removeAttachments'),
            description: [names?.join(', '), t('confirmation.account.removeFile')].filter(Boolean).join(' · '),
            confirmLabel: t('candidate.ui.save-value1', undefined, { value1: category.value.singular }), confirmIcon: 'save',
        }))) return;
    }
    await run(async () => {
        const editing = editor.value.id;
        const path = editing ? apiRoutes.audienceCandidateProfileEntriesUpdate(editing) : apiRoutes.audienceCandidateProfileEntriesStore();
        const values = { ...draft.value };
        const attachments = Object.values(values).some((value) => value instanceof File || (Array.isArray(value) && value.some((file) => file instanceof File)));
        if (attachments) {
            await storeProfileEntry(path, multipart(props.type, values, editing));
        } else {
            const data = Object.fromEntries(Object.entries(values).map(([field, value]) => [field, value === '' ? null : value]));
            if (editing) await updateProfileEntry(path, { data });
            else await storeProfileEntry(path, { type: props.type, data });
        }
        editor.value = null;
        await refresh(editing ? meta.value.current_page : 1);
        emit('saved');
    }, 'candidate.records.saved');
}

function requestRemoval(record, title) {
    const attached = record.document_url || record.assets?.length;
    runConfirmed(() => ({
        title: t('candidate.ui.remove-this-value1', undefined, { value1: category.value.singular }),
        description: [title || category.value.title, attached && t('confirmation.account.removeFile')].filter(Boolean).join(' · '),
        confirmLabel: t('common.ui.confirm-removal'), confirmIcon: 'delete',
    }), async () => {
        const removed = await run(async () => {
            await deleteProfileEntry(record.id);
            if (editor.value?.id === record.id) editor.value = null;
            await refresh(entries.value?.length === 1 ? Math.max(1, meta.value.current_page - 1) : meta.value.current_page);
            emit('saved');
        }, 'candidate.records.removed');
        return removed || problem.value;
    });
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
            const response = await listProfileEntries({ params: { type: props.type, page: destination } });
            neighbor = direction < 0 ? response.data.at(-1) : response.data[0];
        }
        if (!neighbor) {
            await refresh();
            problem.value = t('candidate.experience.changed');
            return false;
        }
        const ids = direction < 0 ? [entry.id, neighbor.id] : [neighbor.id, entry.id];
        await reorderExperience({ ids });
        await refresh(destination);
        await nextTick();
        document.getElementById(`candidate-work-${entry.id}`)?.focus();
    }, 'candidate.experience.orderSaved');
}

function assetRemoval(asset) {
    const selected = draft.value.remove_asset_ids ?? [];
    draft.value = { ...draft.value, remove_asset_ids: selected.includes(asset.id)
        ? selected.filter((id) => id !== asset.id) : [...selected, asset.id] };
}

function fieldId(path) {
    const key = path.split('.')[0].replace(/_document$/, '');
    if (key === 'country_code') return 'candidate-entry-location';
    if (key === 'region_id' || key === 'city_id') return `candidate-entry-location-${key.replace('_id', '')}`;
    if (key === 'remove_asset_ids') return 'candidate-entry-assets';
    return `candidate-entry-${key === 'duties' ? 'responsibilities' : key}`;
}

</script>

<template>
    <section :class="card" class="space-y-4">
        <UiRegion as="header" layout="toolbar">
            <UiHeading as="h2" class="ui-editor-heading text-section-heading">
                <UiIcon :name="icon" size="navigation" decorative />
                <span>{{ category.title }}</span>
            </UiHeading>
            <UiButton icon="add" :disabled="busy || pending || !!editor" @click="start()">
                {{ t('candidate.ui.add-value1', undefined, { value1: category.singular }) }}
            </UiButton>
        </UiRegion>

        <p v-if="problem && !editor" role="alert" class="text-sm text-danger">{{ problem }}</p>
        <p v-if="notice" role="status" class="text-sm text-success">{{ notice }}</p>
        <UiForm v-if="editor" :validation-route="editor.id ? 'audience.candidate.profile.entries.update' : 'audience.candidate.profile.entries.store'"
            :validation-values="{ type, data: draft }" :validation-issues="localIssues" :aria-labelledby="editorId"
            class="ui-editor-form candidate-entry-editor" @submit="save">
            <UiHeading as="h3" class="ui-editor-heading">
                <UiIcon :name="editor.id ? 'edit' : 'add'" decorative />
                <span :id="editorId" ref="editorTitle" tabindex="-1" class="scroll-mt-20">
                    {{ editor.id ? t('candidate.records.edit', undefined, { entry: category.singular }) : t('candidate.ui.add-value1', undefined, { value1: category.singular }) }}
                </span>
            </UiHeading>
            <FormErrorSummary :errors="errors" :title="t('auth.failure.validation')"
                :field-ids="Object.fromEntries(Object.keys(errors).map((key) => [key, fieldId(key)]))" focus-on-error />
            <p v-if="problem && !Object.keys(errors).length" role="alert" class="text-sm text-danger">{{ problem }}</p>
            <component :is="category.component" v-model="draft" :errors="errors" :busy="pending" :skills="editingSkills" :evidence="editor.evidence ?? []"
                v-bind="type === 'work' ? { legacyAchievements: legacyWorkAchievements } : {}"
                v-on="type === 'portfolio' ? { imageReady: savePortfolioImage } : {}" />
            <FormCheckbox icon="security" v-if="editor.document_url" id="candidate-entry-remove_document" v-model="draft.remove_document" class="mr-2" :label="t('candidate.ui.remove-attached-certificate-document')" />
            <FormGroup v-if="editor.assets?.length" id="candidate-entry-assets" tabindex="-1"
                class="ui-editor-group space-y-2" :legend="t('candidate.ui.existing-files')" icon="file">
                <FormCheckbox icon="photo" v-for="asset in editor.assets" :key="asset.id" class="mr-2"
                    :model-value="Boolean(draft.remove_asset_ids?.includes(asset.id))" :disabled="pending"
                    :label="t('candidate.ui.remove-value1', undefined, { value1: asset.name })" @update:model-value="assetRemoval(asset)" />
            </FormGroup>
            <UiRegion class="ui-editor-actions">
                <UiButton icon="close" variant="secondary" :disabled="pending" @click="cancelEdit">{{ t('editor.cancel') }}</UiButton>
                <UiButton icon="save" type="submit" :aria-haspopup="removingFiles ? 'dialog' : undefined" :disabled="pending">{{ t('candidate.ui.save-value1', undefined, { value1: category.singular }) }}</UiButton>
            </UiRegion>
        </UiForm>

        <StateBlock v-if="busy" state="loading" />
        <StateBlock v-else-if="error" :state="errorState" :message="error" :action-label="t('jobs.search.retry')" @action="refresh()" />
        <template v-else-if="!entries?.length && !legacySkills.length">
            <StateBlock v-if="!editor" :title="t('candidate.records.empty', undefined, { section: category.title })" />
        </template>
        <UiTimeline v-else-if="type === 'work'" :items="entries" :label="category.title">
            <template #marker><span class="ui-timeline-icon mt-3 p-1"><UiIcon name="jobs" /></span></template>
            <template #default="{ item, index }">
                <ProfileEntryCard :id="`candidate-work-${item.id}`" tabindex="-1" :record="item" :busy="pending"
                    :can-move-up="canMove(index, -1)" :can-move-down="canMove(index, 1)"
                    @move-up="move(index, -1)" @move-down="move(index, 1)" @edit="start(item)" @remove="requestRemoval(item, $event)" />
            </template>
        </UiTimeline>
        <div v-else class="space-y-4">
            <div v-for="group in entryGroups" :key="group.key">
                <UiHeading as="h3" v-if="group.labelKey" class="mb-2 text-card-title">{{ t(group.labelKey) }}</UiHeading>
                <ol class="space-y-3">
                    <li v-for="record in group.records" :key="record.id">
                        <ProfileEntryCard :record="record" :skills="skills" :busy="pending"
                            @edit="start(record)" @remove="requestRemoval(record, $event)" />
                    </li>
                    <li v-for="skill in group.legacy" :key="`legacy-${skill.id}`" class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-subtle bg-canvas p-4">
                        <span class="font-medium">{{ skill.name }}</span>
                        <UiButton icon="add" variant="secondary" :disabled="pending" @click="start(null, { skill_id: skill.id })">{{ t('candidate.ui.add-skill-details') }}</UiButton>
                    </li>
                </ol>
            </div>
        </div>
        <UiPagination class="mt-5" :page="meta.current_page" :last-page="meta.last_page" :loading="busy || pending" size="md" compact @update:page="refresh" />
    </section>
    <UiConfirmDialog v-bind="confirmation" />
</template>
