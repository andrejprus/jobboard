<script setup lang="ts">
import { JobStatus } from '@/generated/enums';
import { computed, useId } from 'vue';
import { useRouter, type RouteLocationRaw } from 'vue-router';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiIconButton from '@/components/ui/UiIconButton.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { statusLabel } from '@/localization/statusLabel';
import { formatDate } from '@/localization/format';
import { relativeJobDate } from '@/modules/jobs/utils/jobDate';
import { jobWorkLabels } from '@/modules/jobs/utils/jobPresentation';
import { useLanguageStore } from '@/stores/language';
import type { JobCardApplication } from '@/types/openapi.generated';
import type { JobCardListing } from '@/modules/jobs/types/jobCard';
import JobSalary from './JobSalary.vue';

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
const titleId = useId();
const router = useRouter();
const language = useLanguageStore();
const { text: t } = language;
const details = computed(() => ({ name: 'job-details', params: { slug: props.job.slug } }));
const postedAt = computed(() => props.job.posted_at ?? props.job.created_at);
const fullDate = computed(() => formatDate(postedAt.value, { dateStyle: 'medium' }, language.current));
const location = computed(() => props.job.location || [props.job.city, props.job.country].filter(Boolean).join(', '));
const metadata = computed(() => [...new Set([
    ...jobWorkLabels(props.job.type, props.job.card?.work_format, t), props.job.card?.experience?.label,
].filter((value) => value && value !== location.value))]);
const skills = computed(() => (props.job.card?.primary_skills ?? props.job.skills ?? []).slice(0, 5));
const favoriteLabel = computed(() => t(props.favorite ? 'jobs.card.removeFavorite' : 'jobs.card.saveFavorite'));
const excerpt = computed(() => {
    const text = (props.job.card?.summary || props.job.description || '').replace(/<[^>]*>?/gm, '').trim();
    return text.length > 150 ? text.slice(0, 150) + '...' : text;
});

const applicationLink = computed(() => {
    const destination = { ...details.value, query: { action: 'apply' } };
    return props.favoriteLink && !props.job.card?.external_application && !props.application
        ? { name: 'login', query: { redirect: router.resolve(destination).href } }
        : destination;
});
const mayApply = computed(() => props.showApply && !props.application && props.job.status !== JobStatus.Closed
    && !props.job.card?.application_deadline_passed);
const applyLabel = computed(() => props.job.card?.external_application ? 'jobs.detail.applyExternally'
    : props.favoriteLink ? 'jobs.ui.log-in-to-apply' : 'jobs.ui.apply');
</script>

<template>
    <article data-test="job-card" class="group flex h-full min-w-0 flex-col gap-3 rounded-lg border bg-surface p-4 shadow-sm focus-within:border-primary hover:border-control sm:p-5"
        :aria-labelledby="titleId" :class="selected ? 'border-primary ring-1 ring-primary' : 'border-subtle'">
        <header class="flex items-start gap-3">
            <UiAvatar :name="job.company?.name" :src="job.company?.logo ?? ''" decorative>
                <UiIcon v-if="!job.company?.name" name="companies" size="navigation" />
            </UiAvatar>
            <div class="min-w-0 flex-1 wrap-anywhere">
                <UiHeading :id="titleId" as="h3" class="group-hover:text-primary">
                    <RouterLink :to="details"><bdi>{{ job.title }}</bdi></RouterLink>
                </UiHeading>
                <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-secondary">
                    <bdi v-if="job.company?.name">{{ job.company.name }}</bdi>
                    <UiStatusBadge v-if="job.company?.verified === true" status="verified" :label="t('common.status.verified')" :dot="false" />
                </div>
            </div>
            <UiIconButton v-if="favoriteLink || favorite !== undefined" data-test="job-favorite" variant="ghost" :to="favoriteLink"
                :label="favoriteLabel + ' · ' + job.title" :title="favoriteLabel" :aria-pressed="favoriteLink ? undefined : favorite"
                :disabled="favoriteDisabled" :class="{ 'bg-info-surface text-info': favorite }" @click="!favoriteLink && emit('favorite')">
                <UiIcon name="favorites" size="button" />
            </UiIconButton>
        </header>

        <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-2">
            <ul v-if="location || metadata.length" class="flex flex-wrap gap-x-3 gap-y-1 text-sm text-secondary wrap-anywhere" role="list">
                <li v-if="location" class="flex min-w-0 items-center gap-1">
                    <UiIcon name="location" class="shrink-0" /><span>{{ location }}</span>
                </li>
                <li v-for="value in metadata" :key="value" class="min-w-0">{{ value }}</li>
            </ul>
            <JobSalary :source="job.card?.salary" :legacy="job.salary_range" :currency="job.currency"
                :negotiable="job.card?.salary_negotiable" compact />
        </div>

        <ul v-if="skills.length" class="flex flex-wrap gap-2 wrap-anywhere" role="list" :aria-label="t('common.ui.skills')">
            <li v-for="skill in skills" :key="skill.id" class="min-w-0"><UiBadge variant="neutral" size="sm">{{ skill.name }}</UiBadge></li>
        </ul>
        <p v-if="excerpt" class="text-sm text-secondary wrap-anywhere">{{ excerpt }}</p>

        <footer class="mt-auto flex flex-wrap items-center justify-between gap-2 border-t border-subtle pt-2">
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
                <UiButton v-if="application" :to="applicationLink" variant="secondary" data-test="job-apply">{{ t('jobs.card.viewApplication') }}</UiButton>
                <UiButton v-else-if="mayApply" :to="applicationLink" :variant="favoriteLink ? 'secondary' : 'primary'" data-test="job-apply">
                    {{ t(applyLabel) }}
                </UiButton>
            </div>
        </footer>
    </article>
</template>
