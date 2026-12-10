<script setup lang="ts">
import { JobStatus } from '@/generated/enums';
import { computed } from 'vue';
import type { RouteLocationRaw } from 'vue-router';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiIconButton from '@/components/ui/UiIconButton.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { statusLabel } from '@/composables/candidateWorkspace';
import { formatDate } from '@/localization/format';
import { relativeJobDate } from '@/modules/jobs/utils/jobDate';
import { formatJobSalary, workFormatKey } from '@/modules/jobs/utils/jobPresentation';
import { useLanguageStore } from '@/stores/language';
import type { JobCardApplication } from '@/types/openapi.generated';
import type { JobCardListing } from '@/modules/jobs/types/jobCard';

const props = defineProps<{
    job: JobCardListing;
    selected?: boolean;
    showApply?: boolean;
    application?: JobCardApplication | null;
    favorite?: boolean;
    favoriteLink?: RouteLocationRaw;
    favoriteDisabled?: boolean;
}>();
const emit = defineEmits<{ favorite: [] }>();
const language = useLanguageStore();
const { text: t } = language;
const details = computed(() => ({ name: 'job-details', params: { slug: props.job.slug } }));
const postedAt = computed(() => props.job.posted_at ?? props.job.created_at);
const fullDate = computed(() => formatDate(postedAt.value, { dateStyle: 'medium' }, language.current));
const workFormat = computed(() => {
    const key = workFormatKey(props.job.card?.work_format);
    return key ? t(key) : '';
});
const location = computed(() => props.job.location || [props.job.city, props.job.country].filter(Boolean).join(', '));
const metadata = computed(() => [...new Set([location.value, props.job.type, workFormat.value, props.job.card?.experience?.label].filter(Boolean))]);
const skills = computed(() => (props.job.card?.primary_skills ?? props.job.skills ?? []).slice(0, 5));
const favoriteLabel = computed(() => t(props.favorite ? 'jobs.card.removeFavorite' : 'jobs.card.saveFavorite'));
const excerpt = computed(() => {
    const text = (props.job.card?.summary || props.job.description || '').replace(/<[^>]*>?/gm, '').trim();
    return text.length > 150 ? text.slice(0, 150) + '...' : text;
});

const pay = computed(() => formatJobSalary(props.job.card?.salary, props.job.salary_range, props.job.currency, language.current, t));
</script>

<template>
    <article data-test="job-card" class="group flex h-full min-w-0 flex-col gap-3 rounded-lg border bg-surface p-5 shadow-sm hover:border-control"
        :class="selected ? 'border-primary ring-1 ring-primary' : 'border-subtle'">
        <header class="flex items-start gap-3">
            <UiAvatar v-if="job.company?.name" :name="job.company.name" :src="job.company.logo ?? ''" :initials="job.company.name.charAt(0)" decorative />
            <div class="min-w-0 flex-1 wrap-anywhere">
                <UiHeading as="h3" class="group-hover:text-primary">
                    <RouterLink :to="details">{{ job.title }}</RouterLink>
                </UiHeading>
                <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-secondary">
                    <span v-if="job.company?.name">{{ job.company.name }}</span>
                    <UiStatusBadge v-if="typeof job.company?.verified === 'boolean'" :status="job.company.verified ? 'verified' : 'unverified'"
                        :label="t(job.company.verified ? 'common.status.verified' : 'common.status.unverified')" :dot="false" />
                </div>
            </div>
            <UiIconButton v-if="favoriteLink || favorite !== undefined" data-test="job-favorite" variant="ghost" :to="favoriteLink"
                :label="favoriteLabel + ' · ' + job.title" :title="favoriteLabel" :aria-pressed="favoriteLink ? undefined : favorite"
                :disabled="favoriteDisabled" :class="{ 'bg-info-surface text-info': favorite }" @click="emit('favorite')">
                <UiIcon name="favorites" size="button" />
            </UiIconButton>
        </header>

        <div class="flex flex-wrap gap-2 wrap-anywhere">
            <UiBadge v-for="value in metadata" :key="value" size="sm">{{ value }}</UiBadge>
            <UiBadge size="lg" :variant="pay ? 'success' : 'neutral'" data-test="job-salary">{{ pay || t('jobs.salary.unspecified') }}</UiBadge>
        </div>

        <ul v-if="skills.length" class="flex flex-wrap gap-2 wrap-anywhere" role="list" :aria-label="t('common.ui.skills')">
            <li v-for="skill in skills" :key="skill.id" class="min-w-0"><UiBadge variant="info" size="sm">{{ skill.name }}</UiBadge></li>
        </ul>
        <p v-if="excerpt" class="text-sm text-secondary wrap-anywhere">{{ excerpt }}</p>

        <footer class="mt-auto flex flex-wrap items-center justify-between gap-3 pt-1">
            <div class="flex flex-wrap items-center gap-2 text-meta text-muted">
                <time v-if="postedAt" :datetime="postedAt" :title="fullDate">{{ relativeJobDate(postedAt, language.current) }}</time>
                <UiBadge v-if="job.card?.is_new" size="sm" variant="info">{{ t('jobs.card.new') }}</UiBadge>
                <UiStatusBadge v-if="application" :status="application.status" :label="t('jobs.card.applicationStatus', undefined, {
                    status: application.status === 'offer_accepted' ? t('offers.applicationStatus.offer_accepted') : statusLabel(application.status),
                })" data-test="job-application-status" />
            </div>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                <RouterLink :to="details" class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-primary hover:text-info">
                    {{ t('jobs.ui.view-details') }} <UiIcon name="forward" />
                </RouterLink>
                <slot name="actions" />
                <UiButton v-if="application || (showApply && job.status !== JobStatus.Closed && !job.card?.application_deadline_passed)" :to="{ ...details, hash: '#apply' }"
                    :variant="application ? 'secondary' : 'primary'" data-test="job-apply">
                    {{ t(application ? 'jobs.card.viewApplication' : 'jobs.ui.apply') }}
                </UiButton>
            </div>
        </footer>
    </article>
</template>
