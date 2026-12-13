<script setup lang="ts">
import UiLink from '@/components/ui/UiLink.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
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
import { asJobRecord, formatJobSalary, jobWorkLabels, workFormatKey } from '@/modules/jobs/utils/jobPresentation';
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
    variant?: 'compact' | 'standard' | 'search';
    loadLogosWhenVisible?: boolean;
}>();
const emit = defineEmits<{ favorite: [] }>();
const titleId = useId();
const router = useRouter();
const language = useLanguageStore();
const { text: t } = language;
const compact = computed(() => props.variant === 'compact');
const searchResult = computed(() => props.variant === 'search');
const details = computed(() => ({ name: 'job-details', params: { slug: props.job.slug } }));
const postedAt = computed(() => props.job.posted_at ?? props.job.created_at);
const fullDate = computed(() => formatDate(postedAt.value, { dateStyle: 'medium' }, language.current));
const location = computed(() => props.job.location || [props.job.city, props.job.country].filter(Boolean).join(', '));
const metadata = computed(() => [...new Set([
    props.job.profession?.name ?? props.job.subcategory?.name ?? props.job.category,
    ...jobWorkLabels(props.job.type, props.job.card?.work_format, t), props.job.card?.experience?.label,
].filter((value): value is string => Boolean(value) && value !== location.value && value !== props.job.title))]);
const workFormat = computed(() => {
    const key = workFormatKey(props.job.card?.work_format) ?? workFormatKey(props.job.type?.trim().toLowerCase());
    return key ? t(key) : '';
});
const searchSalary = computed(() => {
    if (!searchResult.value) return '';
    const job = props.job;
    const salary = job.card?.salary_negotiable ? { ...asJobRecord(job.card.salary), negotiable: true } : job.card?.salary;
    return formatJobSalary(salary, job.salary_range, job.currency, language.current, t);
});
const skills = computed(() => (props.job.card?.primary_skills ?? props.job.skills ?? []).slice(0, searchResult.value ? 3 : 5));
const favoriteLabel = computed(() => t(props.favorite ? 'jobs.card.removeFavorite' : 'jobs.card.saveFavorite'));
const excerpt = computed(() => {
    const text = (props.job.card?.summary || props.job.description || '').replace(/<[^>]*>?/gm, '').trim();
    const characters = Array.from(text);
    return characters.length > 150 ? characters.slice(0, 150).join('').trimEnd() + '...' : text;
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

function metadataIcon(value: string) {
    if (value === workFormat.value) return 'remote';
    if (value === props.job.card?.experience?.label) return 'education';
    return 'jobs';
}
</script>

<template>
    <UiCard variant="surface" as="article" data-test="job-card" class="group flex h-full min-w-0 flex-col gap-3 p-4 focus-within:border-primary hover:border-control"
        :aria-labelledby="titleId" :data-variant="variant ?? 'standard'"
        :class="[searchResult ? 'job-result-card sm:px-5' : compact ? '' : 'sm:p-5', selected ? 'border-primary ring-1 ring-primary' : '']">
        <header class="flex min-w-0 gap-3" :class="searchResult ? 'items-start' : 'items-center'">
            <UiAvatar :name="job.company?.name" :src="job.company?.logo ?? ''" :size="compact ? 'sm' : 'md'" :load-when-visible="loadLogosWhenVisible"
                :class="{ 'shrink-0': searchResult }" decorative>
                <UiIcon v-if="!job.company?.name" name="companies" size="navigation" />
            </UiAvatar>
            <div class="min-w-0 flex-1 wrap-anywhere">
                <UiHeading :id="titleId" as="h3" :size="searchResult ? 'md' : undefined" class="group-hover:text-primary">
                    <UiLink :to="details" purpose="record" variant="plain" class="underline-offset-4 hover:underline"><bdi class="font-semibold">{{ job.title }}</bdi></UiLink>
                </UiHeading>
                <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-secondary">
                    <bdi v-if="job.company?.name">{{ job.company.name }}</bdi>
                    <UiStatusBadge v-if="job.company?.verified === true" status="verified" :label="t('common.status.verified')" :dot="false"
                        :icon="searchResult ? 'verification' : undefined" />
                </div>
            </div>
            <UiIconButton v-if="favoriteLink || favorite !== undefined" data-test="job-favorite" variant="ghost" :to="favoriteLink"
                :label="favoriteLabel + ' · ' + job.title" :title="favoriteLabel" :aria-pressed="favoriteLink ? undefined : favorite"
                :disabled="favoriteDisabled" :class="{ 'bg-info-surface text-info': favorite }" @click="!favoriteLink && emit('favorite')">
                <UiIcon name="favorites" :variant="favorite ? 'filled' : 'outline'" size="button" />
            </UiIconButton>
        </header>

        <div class="job-result-details flex min-w-0 flex-wrap gap-x-4 gap-y-2"
            :class="searchResult ? 'items-center' : compact ? 'flex-col items-start' : 'items-baseline justify-between'">
            <div v-if="searchSalary" class="job-result-pay inline-flex min-w-0 max-w-full items-center gap-2 text-xl font-semibold text-success tabular-nums">
                <UiIcon name="salary" size="navigation" class="shrink-0" />
                <span class="wrap-anywhere" data-test="job-salary">{{ searchSalary }}</span>
            </div>
            <JobSalary v-else-if="!searchResult" :source="job.card?.salary" :legacy="job.salary_range" :currency="job.currency"
                :negotiable="job.card?.salary_negotiable" class="min-w-0 max-w-full tabular-nums" />
            <ul v-if="location || metadata.length" class="flex min-w-0 flex-wrap gap-x-3 gap-y-1 text-sm text-secondary wrap-anywhere" role="list">
                <li v-if="location" class="flex min-w-0 items-center gap-1">
                    <UiCountryFlag :code="job.country"><UiIcon name="location" class="shrink-0" /></UiCountryFlag><span>{{ location }}</span>
                </li>
                <li v-for="value in metadata" :key="value" class="min-w-0" :class="{ 'inline-flex items-center gap-1': searchResult }">
                    <UiIcon v-if="searchResult" :name="metadataIcon(value ?? '')" size="inline" class="shrink-0" />
                    {{ value }}
                </li>
            </ul>
        </div>

        <p v-if="excerpt" class="text-sm text-secondary wrap-anywhere" :class="{ 'line-clamp-2': searchResult }">{{ excerpt }}</p>
        <ul v-if="skills.length" class="flex flex-wrap gap-2 wrap-anywhere" role="list" :aria-label="t('common.ui.skills')">
            <li v-for="skill in skills" :key="skill.id" class="min-w-0"><UiBadge variant="neutral" size="sm">{{ skill.name }}</UiBadge></li>
        </ul>

        <footer class="mt-auto flex flex-wrap items-center justify-between gap-2 border-t border-subtle pt-2">
            <div class="flex flex-wrap items-center gap-2 text-meta text-muted">
                <time v-if="postedAt" :datetime="postedAt" :title="fullDate" :class="{ 'inline-flex items-center gap-1': searchResult }">
                    <UiIcon v-if="searchResult" name="time" size="inline" />
                    {{ relativeJobDate(postedAt, language.current) }}
                </time>
                <UiBadge v-if="job.card?.is_new" size="sm" variant="info">{{ t('jobs.card.new') }}</UiBadge>
                <UiStatusBadge v-if="application" :status="application.status" :label="t('jobs.card.applicationStatus', undefined, {
                    status: application.status === 'offer_accepted' ? t('offers.applicationStatus.offer_accepted') : statusLabel(application.status),
                })" data-test="job-application-status" />
            </div>
            <div class="job-result-actions flex flex-wrap items-center gap-x-3 gap-y-2">
                <UiButton :to="details" icon="forward" variant="ghost">{{ t('jobs.ui.view-details') }}</UiButton>
                <slot name="actions" />
                <UiButton icon="resume" v-if="application" :to="applicationLink" variant="secondary" data-test="job-apply">{{ t('jobs.card.viewApplication') }}</UiButton>
                <UiButton icon="forward" v-else-if="mayApply" :to="applicationLink" :variant="favoriteLink ? 'secondary' : 'primary'" data-test="job-apply">
                    {{ t(applyLabel) }}
                </UiButton>
            </div>
        </footer>
    </UiCard>
</template>
