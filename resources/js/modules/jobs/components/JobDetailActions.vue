<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import UiButton from '@/components/ui/UiButton.vue';
import UiIconButton from '@/components/ui/UiIconButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';
import { useJobCardStates } from '../composables/useJobCardStates';

const props = defineProps<{ job: { id: number; slug: string; title: string }; allowFavorite: boolean; mobileTarget?: HTMLElement | null }>();
const JobShareDialog = defineAsyncComponent(() => import('./JobShareDialog.vue'));
const router = useRouter();
const { text: t } = useLanguageStore();
const { viewer, login, states, busy, stateError, favoriteError, retry, toggleFavorite } =
    useJobCardStates(() => props.allowFavorite ? [props.job.id] : []);
const state = computed(() => states.value.get(props.job.id));
const favorite = computed(() => state.value?.is_favorite === true);
const favoriteLabel = computed(() => t(favorite.value ? 'jobs.card.removeFavorite' : 'jobs.card.saveFavorite'));
const favoriteDisabled = computed(() => Boolean(viewer.value && (!state.value || busy.value !== null)));
const link = computed(() => new URL(router.resolve({ name: 'job-details', params: { slug: props.job.slug } }).href, window.location.origin).href);
const shareOpen = ref(false);
const copied = ref(false);
const shareError = ref(false);

watch(() => props.job.id, () => {
    shareOpen.value = false;
    copied.value = false;
    shareError.value = false;
});

async function copyLink() {
    copied.value = false;
    shareError.value = false;
    try {
        await navigator.clipboard.writeText(link.value);
        copied.value = true;
    } catch {
        shareError.value = true;
        shareOpen.value = true;
    }
}

async function share() {
    copied.value = false;
    shareError.value = false;
    if (typeof navigator.share === 'function') {
        try {
            await navigator.share({ title: props.job.title, url: link.value });
            return;
        } catch (reason) {
            if (reason instanceof Error && reason.name === 'AbortError') return;
        }
    }
    shareOpen.value = true;
}
</script>

<template>
    <div class="space-y-2">
        <UiRegion layout="actions">
            <UiButton v-if="allowFavorite && (viewer || login)" variant="secondary" :to="login"
                :aria-pressed="viewer ? favorite : undefined" :disabled="favoriteDisabled"
                data-test="job-detail-favorite" @click="toggleFavorite(job.id)">
                <UiIcon name="favorites" :variant="favorite ? 'filled' : 'outline'" size="button" />{{ favoriteLabel }}
            </UiButton>
            <UiButton variant="secondary" data-test="job-copy-link" @click="copyLink">
                <UiIcon name="copy" size="button" />{{ t('jobs.detail.copyLink') }}
            </UiButton>
            <UiButton variant="secondary" data-test="job-share" @click="share">
                <UiIcon name="share" size="button" />{{ t('jobs.detail.share') }}
            </UiButton>
        </UiRegion>
        <Teleport v-if="mobileTarget && allowFavorite && (viewer || login)" :to="mobileTarget">
            <UiIconButton variant="secondary" :to="login" :label="favoriteLabel" :title="favoriteLabel"
                :aria-pressed="viewer ? favorite : undefined" :disabled="favoriteDisabled"
                data-test="job-mobile-favorite" @click="toggleFavorite(job.id)">
                <UiIcon name="favorites" :variant="favorite ? 'filled' : 'outline'" size="button" />
            </UiIconButton>
        </Teleport>
        <p v-if="copied && !shareOpen" class="text-sm text-success" role="status">{{ t('jobs.detail.linkCopied') }}</p>
        <p v-if="favoriteError" class="text-sm text-danger" role="alert">{{ favoriteError }}</p>
        <div v-if="stateError" class="flex flex-wrap items-center gap-2">
            <p class="text-sm text-danger" role="alert">{{ stateError }}</p>
            <UiButton icon="refresh" variant="ghost" size="sm" @click="retry++">{{ t('jobs.search.retry') }}</UiButton>
        </div>

        <JobShareDialog v-if="shareOpen" :link="link" :share-error="shareError" :copied="copied" @close="shareOpen = false" @copy="copyLink" />
    </div>
</template>
