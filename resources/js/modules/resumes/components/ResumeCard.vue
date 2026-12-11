<script setup lang="ts">
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { defineAsyncComponent } from 'vue';
import FileIcon from '@/components/data-display/FileIcon.vue';
import { enumLabel } from '@/components/forms/enumOptions';
import { PublicEnumGroup, ResumeVisibility } from '@/generated/enums';
import { useLanguageStore } from '@/stores/language';
import { formatNumber } from '@/localization/format';
import { button, card, day, link } from '@/composables/candidateWorkspace';
import ResumeAccessHistory from '@/components/resumes/ResumeAccessHistory.vue';
import type { CandidateResume } from '@/types/openapi.generated';
import { resumeVisibilityLabels } from '../presentation';

const ResumePreview = defineAsyncComponent(() => import('@/components/resumes/ResumePreview.vue'));

defineProps<{ resume: CandidateResume; saving: boolean }>();
const emit = defineEmits(['edit', 'version', 'primary', 'copy', 'share', 'remove']);
const { text: uiText } = useLanguageStore();
const allowsSharing = (resume: CandidateResume) => resume.visibility === ResumeVisibility.Discoverable;
const visibilityLabel = (visibility: CandidateResume['visibility']) => enumLabel(PublicEnumGroup.ResumeVisibility, visibility,
    (key: string) => uiText(key, uiText(resumeVisibilityLabels[visibility])));
const size = (bytes: number) => formatNumber(bytes / 1000, { style: 'unit', unit: 'kilobyte', maximumFractionDigits: 1 });
</script>

<template>
    <li :class="card">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 wrap-anywhere">
                <h2 class="font-semibold text-strong">{{ resume.title }}</h2>
                <p class="mt-1 flex items-center gap-2 text-sm text-secondary"><UiCountryFlag :locale="resume.language" />{{ uiText('resumes.ui.value1-value2-updated-value3', undefined, { value1: (resume.language.toUpperCase()), value2: visibilityLabel(resume.visibility), value3: (day(resume.updated_at)) }) }}</p>
            </div>
            <span v-if="resume.is_primary" class="rounded-sm bg-info-surface px-3 py-1 text-xs font-semibold text-info">{{ uiText('resumes.ui.primary-resume') }}</span>
        </div>
        <div class="mt-4 flex flex-wrap gap-2">
            <button type="button" :class="button" :disabled="saving" @click="emit('edit')">{{ uiText('resumes.ui.edit-details') }}</button>
            <button type="button" :class="button" :disabled="saving" @click="emit('version')">{{ uiText('resumes.ui.new-version') }}</button>
            <button v-if="!resume.is_primary" type="button" :class="button" :disabled="saving"
                @click="emit('primary')">{{ uiText('resumes.ui.make-primary') }}</button>
            <button type="button" :class="button" :disabled="saving" @click="emit('copy')">{{ uiText('resumes.ui.copy') }}</button>
            <button v-if="allowsSharing(resume)" type="button" :class="button" :disabled="saving" @click="emit('share')">{{ uiText('resumes.ui.manage-sharing') }}</button>
            <button type="button" :class="button" :disabled="saving" @click="emit('remove')">{{ uiText('common.ui.remove') }}</button>
        </div>
        <slot />
        <details class="mt-4 rounded-md bg-canvas p-3 text-sm" open>
            <summary class="cursor-pointer font-medium text-strong">{{ uiText('resumes.ui.version-history') }}</summary>
            <ol class="mt-2 divide-y divide-subtle">
                <li v-for="version in resume.versions" :key="version.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <div>
                        <span class="font-medium">{{ uiText('common.ui.version-value1', undefined, { value1: (version.version) }) }}</span>
                        <p class="flex min-w-0 items-center gap-2 text-secondary">
                            <FileIcon :extension="version.format" />
                            <span class="min-w-0 wrap-anywhere">
                                {{ version.format.toUpperCase() }} · {{ size(version.size_bytes) }} · {{ day(version.created_at) }}
                                <template v-if="version.language && version.language !== resume.language"> · <UiFlagLabel :locale="version.language" :label="version.language.toUpperCase()" /></template>
                            </span>
                        </p>
                        <ResumeAccessHistory v-if="version.views || version.downloads" :resume-id="resume.id" :version-id="version.id"
                            :views="version.views" :downloads="version.downloads" />
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <ResumePreview v-if="version.preview_url" :url="version.preview_url"
                            :label="version.format === 'docx' ? uiText('resumes.ui.text-preview') : uiText('common.ui.preview')" />
                        <a v-if="version.pdf_url" :href="version.pdf_url" :class="link">{{ uiText('resumes.ui.export-pdf') }}</a>
                        <a :href="version.download_url" :class="link">{{ uiText('common.ui.download') }}</a>
                    </div>
                </li>
            </ol>
        </details>
    </li>
</template>
