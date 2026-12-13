<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import { computed } from 'vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import { responsiveMedia } from '@/components/data-display/imageVariants';
import { enumLabel } from '@/components/forms/enumOptions';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { CompanyVerificationStatus, PublicEnumGroup } from '@/generated/enums';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import type { PublicCompanyResponse } from '@/types/openapi.generated';

type CompanyProfilePresentation = NonNullable<PublicCompanyResponse['data']['profile']> & {
    tagline?: string | null;
    size_group?: string | null;
};
const props = defineProps<{
    company: Omit<PublicCompanyResponse['data'], 'profile' | 'sections'> & {
        profile?: CompanyProfilePresentation | null;
        sections?: { locations?: { is_headquarters: boolean; city?: string | null; region?: string | null; country?: string | null; country_code?: string | null }[] } | null;
    };
    website: string | null;
}>();
const emit = defineEmits<{ openJobs: [] }>();
const language = useLanguageStore();
const { text: t } = language;
const profile = computed(() => props.company.profile);
const headquarters = computed(() => props.company.sections?.locations?.find((office) => office.is_headquarters));
const location = computed(() => {
    const place = headquarters.value ?? profile.value?.location;
    return [...new Set([place?.city, place?.region, place?.country].filter(Boolean))].join(', ');
});
const size = computed(() => {
    const group = profile.value?.size_group ?? profile.value?.company_size;
    return group ? enumLabel(PublicEnumGroup.CompanySize, group, t) : profile.value?.size;
});
const cover = computed(() => profile.value?.cover_url ? responsiveMedia(profile.value.cover_url, [320, 480, 768, 1024, 1440]) : null);
const openings = computed(() => formatNumber(props.company.jobs_count, {}, language.current));
</script>

<template>
    <UiCard variant="surface" as="header" class="min-w-0 overflow-hidden" data-test="company-brand-header">
        <div class="grid min-w-0" :class="{ 'lg:grid-cols-5': cover }">
            <div class="grid min-w-0 content-center gap-4 p-4 sm:gap-5 sm:p-6 lg:p-8" :class="{ 'lg:col-span-3': cover }">
                <div class="flex min-w-0 items-center gap-3 sm:gap-4">
                    <UiAvatar :src="company.logo" :name="company.name" size="lg" decorative />
                    <div class="ui-section-flow justify-items-start">
                        <UiHeading as="h1" size="xl" class="wrap-anywhere">{{ company.name }}</UiHeading>
                        <UiStatusBadge v-if="company.verified" :status="CompanyVerificationStatus.Verified"
                            :label="t('company.public.verified')" icon="verification" />
                    </div>
                </div>
                <p v-if="profile?.tagline" class="text-body font-semibold text-strong wrap-anywhere">{{ profile.tagline }}</p>
                <p v-if="profile?.short_description || company.description" class="line-clamp-3 text-body text-secondary wrap-anywhere">
                    {{ profile?.short_description || company.description }}
                </p>
                <p v-if="location" class="flex min-w-0 items-center gap-2 text-sm text-secondary wrap-anywhere">
                    <UiCountryFlag :code="headquarters?.country_code ?? profile?.country_code"><UiIcon name="location" class="shrink-0" /></UiCountryFlag>
                    <span>{{ location }}</span>
                </p>
                <UiRegion v-if="company.jobs_count || website" layout="actions">
                    <UiButton v-if="company.jobs_count" icon="jobs" @click="emit('openJobs')">{{ t('company.public.jobs') }}</UiButton>
                    <UiButton v-if="website" :href="website" variant="secondary" target="_blank" rel="noopener noreferrer">
                        {{ t('company.public.website') }}
                        <template #trailing><UiIcon name="external" size="button" /></template>
                    </UiButton>
                </UiRegion>
            </div>
            <div v-if="cover" class="relative aspect-company-cover overflow-hidden bg-surface-muted lg:col-span-2 lg:aspect-auto">
                <img class="absolute inset-0 h-full w-full object-cover" width="1024" height="576" alt="" decoding="async"
                    sizes="(min-width: 90rem) 32rem, (min-width: 64rem) 40vw, calc(100vw - 1.5rem)" :srcset="cover.srcset" :src="cover.src">
            </div>
        </div>
        <dl class="flex flex-wrap items-start gap-x-8 gap-y-3 border-t border-subtle bg-surface-muted px-4 py-4 text-sm sm:px-6 lg:px-8">
            <div v-if="profile?.industry" class="min-w-0 space-y-1">
                <dt class="flex items-center gap-2 text-secondary"><UiIcon name="category" />{{ t('company.editor.field.industry') }}</dt>
                <dd class="font-semibold text-strong wrap-anywhere">{{ profile.industry }}</dd>
            </div>
            <div v-if="size" class="min-w-0 space-y-1">
                <dt class="flex items-center gap-2 text-secondary"><UiIcon name="team" />{{ t('company.editor.field.size') }}</dt>
                <dd class="font-semibold text-strong wrap-anywhere">{{ size }}</dd>
            </div>
            <div class="space-y-1">
                <dt class="flex items-center gap-2 text-secondary"><UiIcon name="jobs" />{{ t('company.public.jobs') }}</dt>
                <dd class="font-semibold text-strong tabular-nums">{{ openings }}</dd>
            </div>
        </dl>
    </UiCard>
</template>
