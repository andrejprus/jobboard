<script setup lang="ts">
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';
import { onBeforeUnmount, ref } from 'vue';
import UiButton from '@/components/ui/UiButton.vue';
import { loadResumeAccessHistory } from '@/modules/resumes/api';
import type { ResumeAccessEvent } from '@/types/openapi.generated';
import { day } from '@/composables/candidateWorkspace';
import { useLanguageStore } from '@/stores/language';

const props = defineProps<{ resumeId: number; versionId: number; views: number; downloads: number }>();
const { text: t } = useLanguageStore();
const items = ref<ResumeAccessEvent[]>([]);
const cursors = [null] as (string | null)[];
const page = ref(0);
const next = ref<string | null>(null);
const loading = ref(false);
const failed = ref(false);
const loaded = ref(false);
let request: AbortController | null = null;
let retryPage = { cursor: null as string | null, position: 0 };

async function load(cursor: string | null, position: number) {
    if (loading.value) return;
    loading.value = true;
    failed.value = false;
    retryPage = { cursor, position };
    const active = new AbortController();
    request = active;
    try {
        const response = await loadResumeAccessHistory(props.resumeId, props.versionId, { params: { cursor }, signal: active.signal });
        if (active.signal.aborted) return;
        items.value = response.data;
        next.value = response.next_cursor;
        cursors[position] = cursor;
        page.value = position;
        loaded.value = true;
    } catch {
        if (!active.signal.aborted) failed.value = true;
    } finally {
        if (!active.signal.aborted) loading.value = false;
    }
}

function open(event: Event) {
    if (event.target instanceof HTMLDetailsElement && event.target.open && !loaded.value && !failed.value) void load(null, 0);
}

onBeforeUnmount(() => request?.abort());
</script>

<template>
    <UiDisclosure class="text-secondary" @toggle="open" summary-class="cursor-pointer" :summary="t('resumes.ui.value1-previews-value2-downloads', undefined, { value1: views, value2: downloads })">
        <UiLoadingState v-if="loading" :layout="loaded ? 'inline' : 'panel'" :label="t('common.ui.loading')" />
        <div v-if="failed" class="my-2 flex flex-wrap items-center gap-2">
            <p role="alert">{{ t('resumes.history.loadError') }}</p>
            <UiButton icon="refresh" variant="secondary" size="sm" @click="load(retryPage.cursor, retryPage.position)">{{ t('common.retry') }}</UiButton>
        </div>
        <p v-if="loaded && !items.length">{{ t('resumes.history.empty') }}</p>
        <ul v-if="items.length" class="my-1 space-y-1">
            <li v-for="event in items" :key="event.id">
                {{ event.company || t('common.ui.employer') }} · {{ event.kind === 'resume_view' ? t('common.ui.preview') : t('common.ui.download') }} ·
                <time :datetime="event.created_at">{{ day(event.created_at) }}</time>
            </li>
        </ul>
        <div v-if="page || next" class="my-2 flex flex-wrap gap-2">
            <UiButton icon="back" v-if="page > 0" variant="secondary" size="sm" :disabled="loading"
                @click="load(cursors[page - 1], page - 1)">{{ t('resumes.history.newer') }}</UiButton>
            <UiButton icon="forward" v-if="next" variant="secondary" size="sm" :disabled="loading"
                @click="load(next, page + 1)">{{ t('resumes.history.older') }}</UiButton>
        </div>
    </UiDisclosure>
</template>
