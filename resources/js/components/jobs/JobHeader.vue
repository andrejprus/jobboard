<script setup lang="ts">
import UiLink from '@/components/ui/UiLink.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { CompanyVerificationStatus } from '@/generated/enums';
import { useLanguageStore } from '@/stores/language';

defineProps<{
    title: string;
    company?: { name?: string; logo?: string | null; slug?: string; verified?: boolean } | null;
    place?: string;
    country?: string | null;
    labels?: string[];
    preview?: boolean;
}>();
const { text: t } = useLanguageStore();
</script>

<template>
    <header class="job-detail-panel" :class="{ 'border-info-line': !preview }" data-test="job-detail-header">
        <div class="flex flex-wrap items-center gap-3 sm:gap-4">
            <UiAvatar v-if="company?.name" :name="company.name" :src="company.logo ?? ''" :size="preview ? 'md' : 'lg'" decorative />
            <div class="min-w-0 flex-1 wrap-anywhere">
                <UiHeading :as="preview ? 'h2' : 'h1'" size="lg">{{ title }}</UiHeading>
                <div v-if="company?.name" class="mt-1 flex flex-wrap items-center gap-2 text-secondary">
                    <UiLink v-if="company.slug && !preview" purpose="record" variant="plain" :to="{ name: 'company-details', params: { slug: company.slug } }"
                        class="font-medium text-primary hover:underline">{{ company.name }}</UiLink>
                    <span v-else>{{ company.name }}</span>
                    <UiStatusBadge v-if="company.verified === true" :status="CompanyVerificationStatus.Verified"
                        :label="t('company.public.verified')" icon="verification" />
                </div>
            </div>
            <slot name="primary" />
        </div>
        <div v-if="place || labels?.length || $slots.status" class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-secondary">
            <span v-if="place" class="flex min-w-0 items-center gap-1">
                <UiCountryFlag :code="country"><UiIcon name="location" class="shrink-0" /></UiCountryFlag><span>{{ place }}</span>
            </span>
            <span v-for="label in labels" :key="label" class="rounded-md bg-surface-muted px-2 py-1">{{ label }}</span>
            <slot name="status" />
        </div>
        <slot />
    </header>
</template>
