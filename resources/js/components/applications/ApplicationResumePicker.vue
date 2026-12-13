<script setup lang="ts">
import UiSkeleton from '@/components/feedback/UiSkeleton.vue';
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';
import { watch } from 'vue';
import { FormField, FormFileUpload, FormSelect } from '@/components/forms';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import type { CandidateResume } from '@/types/openapi.generated';

defineProps<{
    resumes: CandidateResume[];
    pickerId: string;
    fileId: string;
    showUpload: boolean;
    allowUpload: boolean;
    required: boolean;
    disabled: boolean;
    loading: boolean;
    loaded: boolean;
    hasMore: boolean;
    lookupError: string;
    errors: Record<string, string[]>;
}>();
const version = defineModel<string | number>('version', { required: true });
const file = defineModel<File | null>('file', { required: true });
const emit = defineEmits<{ load: [] }>();
const { text: t } = useLanguageStore();

watch(version, (selected) => {
    if (selected) file.value = null;
});
</script>

<template>
    <section class="grid gap-3">
        <FormField v-if="resumes.length" :id="pickerId" name="resume_version_id" :label="t('jobs.ui.submitted-resume-version')"
            :error="errors.resume_id ?? errors.resume_version_id ?? errors.resume" :disabled="disabled">
            <FormSelect v-model="version" :placeholder="t('jobs.application.noSavedResume')">
                <template #options>
                    <optgroup v-for="document in resumes" :key="document.id" :label="document.title">
                        <option v-for="entry in document.versions" :key="entry.id" :value="entry.id">
                            {{ t('common.ui.value1-version-value2', undefined, { value1: document.title, value2: entry.version }) }}
                        </option>
                    </optgroup>
                </template>
            </FormSelect>
        </FormField>
        <UiLoadingState v-if="loading" :layout="resumes.length ? 'inline' : 'panel'" :label="t('common.ui.loading')">
            <template #skeleton><UiSkeleton shape="control" /></template>
        </UiLoadingState>
        <div v-if="lookupError" class="flex flex-wrap items-center gap-2">
            <p role="alert" class="text-sm text-danger">{{ lookupError }}</p>
            <UiButton icon="refresh" variant="secondary" :disabled="disabled" @click="emit('load')">{{ t('common.retry') }}</UiButton>
        </div>
        <UiButton icon="forward" v-else-if="loaded && hasMore" class="justify-self-start" variant="secondary" :disabled="disabled || loading" @click="emit('load')">
            {{ t('jobs.search.next') }}
        </UiButton>
        <FormField icon="resume" v-if="showUpload" :id="fileId" name="resume_file" :label="t('jobs.application.resumeRequirements')"
            :required="required && !resumes.length" :error="errors.resume_file ?? errors.resume" :disabled="disabled">
            <FormFileUpload v-model="file" accept=".pdf,.docx" :max-size="10 * 1024 * 1024" :max-files="1" />
        </FormField>
        <UiButton icon="resume" v-if="!allowUpload && loaded && !resumes.length" :to="{ name: 'candidate.resumes' }" variant="secondary" class="justify-self-start">
            {{ t('jobs.application.manageResumes') }}
        </UiButton>
    </section>
</template>
