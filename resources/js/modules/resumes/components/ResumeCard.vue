<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { defineAsyncComponent, useId, useTemplateRef, watch } from 'vue';
import FileIcon from '@/components/data-display/FileIcon.vue';
import FormEditable from '@/components/forms/FormEditable.vue';
import { enumLabel } from '@/components/forms/enumOptions';
import { useReferenceName } from '@/components/forms/referenceNames';
import { PublicEnumGroup, ResumeVisibility } from '@/generated/enums';
import { useLanguageStore } from '@/stores/language';
import { formatNumber } from '@/localization/format';
import { card, day } from '@/composables/candidateWorkspace';
import ResumeAccessHistory from '@/components/resumes/ResumeAccessHistory.vue';
import type { CandidateResume } from '@/types/openapi.generated';
import { updateResume } from '../api';
import { resumeVisibilityLabels } from '../presentation';

const ResumePreview = defineAsyncComponent(() => import('@/components/resumes/ResumePreview.vue'));

const props = defineProps<{ resume: CandidateResume; saving: boolean; editingTitle?: boolean }>();
const emit = defineEmits<{
    edit: []; version: []; primary: []; copy: []; share: []; remove: [];
    editing: [active: boolean]; renamed: [resume: CandidateResume];
}>();
const { text: uiText } = useLanguageStore();
const titleId = useId();
const titleArea = useTemplateRef('titleArea');
const languageName = useReferenceName('language');
const allowsSharing = (resume: CandidateResume) => resume.visibility === ResumeVisibility.Discoverable;
const visibilityLabel = (visibility: CandidateResume['visibility']) => enumLabel(PublicEnumGroup.ResumeVisibility, visibility,
    (key: string) => uiText(key, uiText(resumeVisibilityLabels[visibility])));
const size = (bytes: number) => formatNumber(bytes / 1000, { style: 'unit', unit: 'kilobyte', maximumFractionDigits: 1 });

// A deferred locale reload can keep the edit trigger disabled when the editor closes.
let restoreFocus = false;
watch(() => props.editingTitle, (editing) => { restoreFocus = !editing && props.saving; });
watch(() => props.saving, (saving) => {
    if (saving || !restoreFocus) return;
    restoreFocus = false;
    if (document.activeElement === document.body) titleArea.value?.querySelector('button')?.focus();
}, { flush: 'post' });

async function saveTitle(title: string) {
    const { id } = props.resume;
    const { data } = await updateResume(id, { title });
    if (data.id !== id || !data.title?.trim()) throw new Error(uiText('errors.saveFailed'));
    emit('renamed', data);
    return data.title;
}
</script>

<template>
    <li :class="card" class="candidate-record-card">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div ref="titleArea" class="min-w-0 grow wrap-anywhere">
                <UiHeading v-if="editingTitle" as="h2" :id="titleId" class="sr-only"><bdi>{{ resume.title }}</bdi></UiHeading>
                <FormEditable :key="resume.id" name="title" icon="resume" :label="uiText('resumes.library.title')"
                    :model-value="resume.title" required :maxlength="150" :disabled="saving && !editingTitle"
                    validation-route="audience.candidate.resumes.update" :validation-route-params="{ id: resume.id }"
                    :save="saveTitle" @editing="emit('editing', $event)">
                    <template #preview="{ value }">
                        <UiHeading as="h2" :id="titleId" class="ui-editor-heading">
                            <UiIcon name="resume" size="navigation" decorative />
                            <bdi>{{ value }}</bdi>
                        </UiHeading>
                    </template>
                </FormEditable>
                <p class="mt-1 flex items-center gap-2 text-sm text-secondary"><UiCountryFlag :locale="resume.language" />{{ uiText('resumes.ui.value1-value2-updated-value3', undefined, { value1: languageName(resume.language), value2: visibilityLabel(resume.visibility), value3: day(resume.updated_at) }) }}</p>
            </div>
            <UiBadge v-if="resume.is_primary" variant="info">{{ uiText('resumes.ui.primary-resume') }}</UiBadge>
        </div>
        <UiRegion class="candidate-record-actions mt-4">
            <UiButton icon="edit" variant="secondary" aria-haspopup="dialog" :aria-describedby="titleId" :disabled="saving" @click="emit('edit')">{{ uiText('resumes.ui.edit-details') }}</UiButton>
            <UiButton icon="add" variant="secondary" aria-haspopup="dialog" :aria-describedby="titleId" :disabled="saving" @click="emit('version')">{{ uiText('resumes.ui.new-version') }}</UiButton>
            <UiButton v-if="!resume.is_primary" icon="favorites" variant="ghost" :aria-describedby="titleId" :disabled="saving" @click="emit('primary')">{{ uiText('resumes.ui.make-primary') }}</UiButton>
            <UiButton icon="copy" variant="ghost" :aria-describedby="titleId" :disabled="saving" @click="emit('copy')">{{ uiText('resumes.ui.copy') }}</UiButton>
            <UiButton v-if="allowsSharing(resume)" icon="share" variant="ghost" :aria-describedby="titleId" :disabled="saving" @click="emit('share')">{{ uiText('resumes.ui.manage-sharing') }}</UiButton>
            <UiButton icon="delete" variant="ghost" aria-haspopup="dialog" :aria-describedby="titleId" :disabled="saving" @click="emit('remove')">{{ uiText('common.ui.remove') }}</UiButton>
        </UiRegion>
        <slot />
        <UiDisclosure icon="history" open :summary="uiText('resumes.ui.version-history')" class="mt-4 text-sm">
            <ol class="mt-2 divide-y divide-subtle">
                <li v-for="version in resume.versions" :key="version.id" class="ui-split py-2">
                    <div class="min-w-0">
                        <span class="font-medium">{{ uiText('common.ui.version-value1', undefined, { value1: (version.version) }) }}</span>
                        <p v-if="version.occupation_label" class="wrap-anywhere"><bdi>{{ version.occupation_label }}</bdi></p>
                        <p class="ui-row min-w-0 text-secondary">
                            <FileIcon :extension="version.format" />
                            <span class="min-w-0 wrap-anywhere">
                                {{ version.format.toUpperCase() }} · {{ size(version.size_bytes) }} · {{ day(version.created_at) }}
                                <template v-if="version.language && version.language !== resume.language"> · <UiFlagLabel :locale="version.language" :label="languageName(version.language)" /></template>
                            </span>
                        </p>
                        <ResumeAccessHistory v-if="version.views || version.downloads" :resume-id="resume.id" :version-id="version.id"
                            :views="version.views" :downloads="version.downloads" />
                    </div>
                    <UiRegion class="candidate-record-actions">
                        <ResumePreview v-if="version.preview_url" :url="version.preview_url"
                            :label="version.format === 'docx' ? uiText('resumes.ui.text-preview') : uiText('common.ui.preview')" />
                        <UiButton v-if="version.pdf_url" :href="version.pdf_url" icon="file-pdf" variant="secondary" size="sm">{{ uiText('resumes.ui.export-pdf') }}</UiButton>
                        <UiButton :href="version.download_url" icon="download" variant="secondary" size="sm">{{ uiText('common.ui.download') }}</UiButton>
                    </UiRegion>
                </li>
            </ol>
        </UiDisclosure>
    </li>
</template>
