<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { defineAsyncComponent } from 'vue';
import FileIcon from '@/components/data-display/FileIcon.vue';
import { enumLabel } from '@/components/forms/enumOptions';
import { PublicEnumGroup, ResumeVisibility } from '@/generated/enums';
import { useLanguageStore } from '@/stores/language';
import { formatNumber } from '@/localization/format';
import { button, card, day } from '@/composables/candidateWorkspace';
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
                <UiHeading as="h2" class="font-semibold text-strong">{{ resume.title }}</UiHeading>
                <p class="mt-1 flex items-center gap-2 text-sm text-secondary"><UiCountryFlag :locale="resume.language" />{{ uiText('resumes.ui.value1-value2-updated-value3', undefined, { value1: (resume.language.toUpperCase()), value2: visibilityLabel(resume.visibility), value3: (day(resume.updated_at)) }) }}</p>
            </div>
            <span v-if="resume.is_primary" class="rounded-sm bg-info-surface px-3 py-1 text-xs font-semibold text-info">{{ uiText('resumes.ui.primary-resume') }}</span>
        </div>
        <div class="mt-4 flex flex-wrap gap-2">
            <UiButton variant="secondary" type="button" :class="button" :disabled="saving" @click="emit('edit')"><UiIcon name="edit" size="inline" /> {{ uiText('resumes.ui.edit-details') }}</UiButton>
            <UiButton variant="secondary" type="button" :class="button" :disabled="saving" @click="emit('version')"><UiIcon name="add" size="inline" /> {{ uiText('resumes.ui.new-version') }}</UiButton>
            <UiButton variant="secondary" v-if="!resume.is_primary" type="button" :class="button" :disabled="saving"
                @click="emit('primary')"><UiIcon name="favorites" size="inline" /> {{ uiText('resumes.ui.make-primary') }}</UiButton>
            <UiButton variant="secondary" type="button" :class="button" :disabled="saving" @click="emit('copy')"><UiIcon name="copy" size="inline" /> {{ uiText('resumes.ui.copy') }}</UiButton>
            <UiButton variant="secondary" v-if="allowsSharing(resume)" type="button" :class="button" :disabled="saving" @click="emit('share')"><UiIcon name="share" size="inline" /> {{ uiText('resumes.ui.manage-sharing') }}</UiButton>
            <UiButton variant="secondary" type="button" :class="button" :disabled="saving" @click="emit('remove')"><UiIcon name="delete" size="inline" /> {{ uiText('common.ui.remove') }}</UiButton>
        </div>
        <slot />
        <details class="mt-4 rounded-md bg-canvas p-3 text-sm" open>
            <summary class="cursor-pointer font-medium text-strong">{{ uiText('resumes.ui.version-history') }}</summary>
            <ol class="mt-2 divide-y divide-subtle">
                <li v-for="version in resume.versions" :key="version.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <div class="min-w-0">
                        <span class="font-medium">{{ uiText('common.ui.version-value1', undefined, { value1: (version.version) }) }}</span>
                        <p v-if="version.category_key || version.subcategory_code || version.profession_code" class="wrap-anywhere">
                            <bdi v-if="version.profession_code || version.subcategory_code" class="me-2 tabular-nums text-secondary">{{ version.profession_code || version.subcategory_code }}</bdi>
                            <bdi>{{ version.occupation_label || (!version.profession_code && !version.subcategory_code ? version.category_key : '') }}</bdi>
                        </p>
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
                    <UiRegion layout="actions">
                        <ResumePreview v-if="version.preview_url" :url="version.preview_url"
                            :label="version.format === 'docx' ? uiText('resumes.ui.text-preview') : uiText('common.ui.preview')" />
                        <UiButton v-if="version.pdf_url" :href="version.pdf_url" icon="file-pdf" variant="secondary" size="sm">{{ uiText('resumes.ui.export-pdf') }}</UiButton>
                        <UiButton :href="version.download_url" icon="download" variant="secondary" size="sm">{{ uiText('common.ui.download') }}</UiButton>
                    </UiRegion>
                </li>
            </ol>
        </details>
    </li>
</template>
