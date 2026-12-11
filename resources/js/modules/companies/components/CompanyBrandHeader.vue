<script setup lang="ts">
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

const props = defineProps<{ company: PublicCompanyResponse['data']; website: string | null }>();
const emit = defineEmits<{ openJobs: [] }>();
const language = useLanguageStore();
const { text: t } = language;
const profile = computed(() => props.company.profile);
const location = computed(() => {
    const place = profile.value?.location;
    return [...new Set([place?.city, place?.region, place?.country].filter(Boolean))].join(', ');
});
const size = computed(() => profile.value?.company_size
    ? enumLabel(PublicEnumGroup.CompanySize, profile.value.company_size, t)
    : profile.value?.size);
const cover = computed(() => profile.value?.cover_url ? responsiveMedia(profile.value.cover_url, [320, 480, 768, 1024, 1440]) : null);
const openings = computed(() => formatNumber(props.company.jobs_count, {}, language.current));
</script>

<template>
    <header class="ui-surface grid overflow-hidden" :class="{ 'lg:grid-cols-5': cover }" data-test="company-brand-header">
        <div class="min-w-0 space-y-4 p-4 sm:p-6 lg:p-8" :class="{ 'lg:col-span-3': cover }">
            <div class="flex items-start gap-3 sm:gap-4">
                <UiAvatar :src="company.logo" :name="company.name" size="lg" decorative />
                <div class="min-w-0 space-y-2">
                    <UiHeading as="h1" size="xl" class="wrap-anywhere">{{ company.name }}</UiHeading>
                    <div v-if="company.verified || location" class="flex flex-wrap items-center gap-x-3 gap-y-2">
                        <UiStatusBadge v-if="company.verified" :status="CompanyVerificationStatus.Verified" :label="t('company.public.verified')" icon="verification" />
                        <p v-if="location" class="flex min-w-0 items-start gap-1 text-sm text-secondary wrap-anywhere">
                            <UiCountryFlag :code="profile?.country_code"><UiIcon name="location" class="shrink-0" /></UiCountryFlag><span>{{ location }}</span>
                        </p>
                    </div>
                </div>
            </div>
            <p v-if="profile?.short_description" class="max-w-prose text-body text-secondary wrap-anywhere">{{ profile.short_description }}</p>

            <div v-if="company.jobs_count || website" class="flex flex-wrap items-center gap-2">
                <UiButton v-if="company.jobs_count" icon="jobs" @click="emit('openJobs')">{{ t('company.public.jobs') }}</UiButton>
                <UiButton v-if="website" :href="website" variant="secondary" target="_blank" rel="noopener noreferrer">
                    {{ t('company.public.website') }}
                    <template #trailing><UiIcon name="external" size="button" /></template>
                </UiButton>
            </div>

            <dl class="flex flex-wrap gap-x-6 gap-y-3 border-t border-subtle pt-3 text-sm">
                <div v-if="profile?.industry" class="min-w-0 wrap-anywhere">
                    <dt class="text-secondary">{{ t('company.editor.field.industry') }}</dt>
                    <dd class="font-semibold text-strong">{{ profile.industry }}</dd>
                </div>
                <div v-if="size" class="min-w-0 wrap-anywhere">
                    <dt class="text-secondary">{{ t('company.editor.field.size') }}</dt>
                    <dd class="font-semibold text-strong">{{ size }}</dd>
                </div>
                <div>
                    <dt class="text-secondary">{{ t('company.public.jobs') }}</dt>
                    <dd class="text-body font-semibold text-strong tabular-nums">{{ openings }}</dd>
                </div>
            </dl>
        </div>
        <div v-if="cover" class="relative aspect-video overflow-hidden bg-canvas lg:col-span-2 lg:aspect-auto">
            <img class="absolute inset-0 h-full w-full object-cover" width="1024" height="576" alt="" decoding="async"
                sizes="(min-width: 90rem) 32rem, (min-width: 64rem) 40vw, calc(100vw - 1.5rem)" :srcset="cover.srcset" :src="cover.src">
        </div>
    </header>
</template>
